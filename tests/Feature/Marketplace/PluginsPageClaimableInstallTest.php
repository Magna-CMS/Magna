<?php

declare(strict_types=1);

/**
 * One-click install of a licensed (hub-hosted) plugin from the catalog.
 *
 * magna/defence — proprietary, zero price, hub-hosted, not on Packagist —
 * listed in the catalog with a plain Install button whose click ran
 * `composer require` and died in "could not be found in any version". A
 * claimable plugin now claims its zero-cost licence into the connected
 * Magna Account and installs through the signed archive pipe, exactly as a
 * free theme does; without a connected account the click asks for one
 * instead of failing.
 */

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Magna\AccountCentre\AccountCentreSettings;
use Magna\Admin\Pages\PluginsPage;
use Magna\Auth\Role;
use Magna\Licensing\LicenseClient;
use Magna\Licensing\LicenseInstaller;
use Magna\Marketplace\InstallPluginJob;
use Magna\Marketplace\Marketplace;
use Magna\Users\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('magna'));
    Cache::flush();
});

function claimablePluginAdmin(bool $connected = true): User
{
    $settings = AccountCentreSettings::get();
    $settings->connected = $connected;
    $settings->token = $connected ? 'site-account-token' : null;
    $settings->save();

    $role = Role::factory()->create(['handle' => 'super_admin', 'name' => 'Super Admin', 'is_super_admin' => true]);
    $user = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $user->assignRole($role);

    return $user;
}

/** Catalog with one licensed (hub-hosted) plugin. */
function fakeLicensedCatalog(bool $claimable = true): void
{
    Http::fake([Marketplace::API_BASE.'/*' => Http::response([[
        'package' => 'acme/defence',
        'name' => 'Acme Defence',
        'shortDescription' => 'Security hardening.',
        'version' => '1.0.0',
        'compat' => '^1.0',
        'pricingModel' => 'free',
        'distribution' => 'hosted_zip',
        'claimable' => $claimable,
    ]])]);
}

it('claims and installs a licensed free plugin in one click when an account is connected', function (): void {
    fakeLicensedCatalog();
    Queue::fake();
    $this->actingAs(claimablePluginAdmin());

    $client = $this->mock(LicenseClient::class);
    $client->shouldReceive('claimFree')->once()->with('acme/defence')
        ->andReturn(['ok' => true, 'license' => ['id' => 42, 'product_slug' => 'acme/defence']]);
    $client->shouldReceive('forgetCache')->once();

    $installer = $this->mock(LicenseInstaller::class);
    $installer->shouldReceive('installLicense')->once()->with(42, 'acme/defence')
        ->andReturn('acme/defence installed and enabled.');

    Livewire::test(PluginsPage::class)
        ->set('pendingPluginName', 'acme/defence')
        ->callAction('install')
        ->assertNotified('acme/defence installed and enabled.');

    // The licence pipe delivered the bytes — Composer was never asked.
    Queue::assertNothingPushed();
});

it('asks for a Magna Account instead of installing when none is connected', function (): void {
    fakeLicensedCatalog();
    Queue::fake();
    $this->actingAs(claimablePluginAdmin(connected: false));

    $client = $this->mock(LicenseClient::class);
    $client->shouldNotReceive('claimFree');

    $installer = $this->mock(LicenseInstaller::class);
    $installer->shouldNotReceive('installLicense');

    Livewire::test(PluginsPage::class)
        ->set('pendingPluginName', 'acme/defence')
        ->callAction('install')
        ->assertNotified('Connect your Magna Account first');

    Queue::assertNothingPushed();
});

it('refuses with the real reason when a hub-hosted plugin is not claimable', function (): void {
    fakeLicensedCatalog(claimable: false);
    Queue::fake();
    $this->actingAs(claimablePluginAdmin());

    $client = $this->mock(LicenseClient::class);
    $client->shouldNotReceive('claimFree');

    Livewire::test(PluginsPage::class)
        ->set('pendingPluginName', 'acme/defence')
        ->callAction('install')
        ->assertNotified("Can't install acme/defence from here yet");

    // `composer require` would only die on "could not be found in any
    // version" — the queue must stay empty.
    Queue::assertNothingPushed();
});

it('routes a licence-gated row to the Magna Account instead of Composer', function (): void {
    // Licensed but with no price offered on this page (sold elsewhere, or
    // corporate-issued): the public registry does not carry it, so Composer
    // could only fail. The click points at the wallet instead.
    Http::fake([Marketplace::API_BASE.'/*' => Http::response([[
        'package' => 'acme/corporate',
        'name' => 'Acme Corporate',
        'version' => '2.0.0',
        'compat' => '^1.0',
        'licenseRequired' => true,
    ]])]);
    Queue::fake();
    $this->actingAs(claimablePluginAdmin());

    Livewire::test(PluginsPage::class)
        ->set('pendingPluginName', 'acme/corporate')
        ->callAction('install')
        ->assertNotified('acme/corporate needs a licence');

    Queue::assertNothingPushed();
});

it('still queues a Composer install for an ordinary catalog plugin', function (): void {
    Http::fake([Marketplace::API_BASE.'/*' => Http::response([[
        'package' => 'acme/forum',
        'name' => 'Acme Forum',
        'version' => '1.2.0',
        'compat' => '^1.0',
    ]])]);
    Queue::fake();
    $this->actingAs(claimablePluginAdmin());

    Livewire::test(PluginsPage::class)
        ->set('pendingPluginName', 'acme/forum')
        ->callAction('install');

    Queue::assertPushed(InstallPluginJob::class, fn (InstallPluginJob $job): bool => $job->package === 'acme/forum');
});

it('keeps the licence claim out of the stalled-install fallback', function (): void {
    // A claimable install runs inline in the request — nothing is recorded
    // for pollInstalls() to pick up, so the page's queue stays empty.
    fakeLicensedCatalog();
    Queue::fake();
    $this->actingAs(claimablePluginAdmin());

    $client = $this->mock(LicenseClient::class);
    $client->shouldReceive('claimFree')->once()
        ->andReturn(['ok' => true, 'license' => ['id' => 7, 'product_slug' => 'acme/defence']]);
    $client->shouldReceive('forgetCache');

    $installer = $this->mock(LicenseInstaller::class);
    $installer->shouldReceive('installLicense')->once()->andReturn('acme/defence installed and enabled.');

    Livewire::test(PluginsPage::class)
        ->set('pendingPluginName', 'acme/defence')
        ->callAction('install')
        ->assertSet('installQueue', []);
});
