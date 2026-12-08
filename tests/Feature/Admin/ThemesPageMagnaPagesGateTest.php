<?php

declare(strict_types=1);

/**
 * Themes render through Magna Pages, so a site without it gets a gate on the
 * Themes screen instead of a theme list it cannot use — with a button that
 * installs Magna Pages through the same queued-with-inline-fallback path the
 * Plugins page uses (PluginInstallStarter + TracksPluginInstalls).
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Magna\Admin\Pages\ThemesPage;
use Magna\Auth\Role;
use Magna\Marketplace\InstallPluginJob;
use Magna\Marketplace\InstallProgress;
use Magna\Marketplace\InstallState;
use Magna\Marketplace\Marketplace;
use Magna\Users\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** @param  list<string>  $permissions */
function pagesGateAdmin(array $permissions = ['panel.access', 'settings.manage', 'plugins.manage']): User
{
    config(['magna.themes_path' => dirname(__DIR__, 2).'/Fixtures/themes']);

    $user = User::factory()->create();
    $role = Role::factory()->create();
    $role->grant(...$permissions);
    $user->assignRole($role);

    return $user;
}

/** Both catalogs cached, Magna Pages listed — so nothing leaves the site. */
function pagesGateCatalog(): void
{
    Cache::put(Marketplace::CACHE_KEY, [[
        'package' => ThemesPage::PAGES_PACKAGE,
        'name' => 'Magna Pages',
        'shortDescription' => 'Pages and site kits.',
        'version' => '1.0.0',
        'compat' => '^1.0',
    ]], 3600);
    Cache::put(Marketplace::CACHE_KEY.'.themes', [], 3600);

    Http::preventStrayRequests();
}

beforeEach(function (): void {
    Cache::flush();
});

it('shows the gate and an install button instead of the themes when Magna Pages is absent', function (): void {
    pagesGateCatalog();
    $this->actingAs(pagesGateAdmin());

    Livewire::test(ThemesPage::class)
        ->assertSet('pagesState', 'missing')
        ->assertSee('Themes need Magna Pages')
        ->assertActionVisible('installPages')
        ->assertActionEnabled('installPages')
        ->assertDontSee('Browse marketplace')
        ->assertDontSee('Upload theme');
});

it('shows the normal themes screen when Magna Pages is enabled', function (): void {
    pagesGateCatalog();
    recordMagnaPagesEnabled();
    $this->actingAs(pagesGateAdmin());

    Livewire::test(ThemesPage::class)
        ->assertSet('pagesState', 'enabled')
        ->assertSee('Browse marketplace')
        ->assertSee('Fixture Theme')
        ->assertDontSee('Themes need Magna Pages');
});

it('sends an installed-but-disabled Magna Pages to the Plugins page rather than reinstalling it', function (): void {
    pagesGateCatalog();
    recordMagnaPagesEnabled(false);
    $this->actingAs(pagesGateAdmin());

    Livewire::test(ThemesPage::class)
        ->assertSet('pagesState', 'disabled')
        ->assertSee('Magna Pages is installed but switched off.')
        ->assertDontSee('Browse marketplace');
});

it('queues the Magna Pages install through the Plugins page install path', function (): void {
    pagesGateCatalog();
    Queue::fake();
    $this->actingAs(pagesGateAdmin());

    Livewire::test(ThemesPage::class)
        ->callAction('installPages')
        ->assertSet('installQueue', [ThemesPage::PAGES_PACKAGE])
        ->assertSee('wire:poll.2s="pollInstalls"', false)
        ->assertDontSee('Browse marketplace');

    Queue::assertPushed(InstallPluginJob::class);
    expect(InstallProgress::read(ThemesPage::PAGES_PACKAGE)['state'])->toBe(InstallState::Queued->value);
});

it('disables the install with a message when the marketplace cannot be reached', function (): void {
    Http::fake(fn () => Http::response('down', 503));
    Queue::fake();
    $this->actingAs(pagesGateAdmin());

    Livewire::test(ThemesPage::class)
        ->assertSet('pagesListed', false)
        ->assertSee('The marketplace could not be reached')
        ->assertActionDisabled('installPages')
        ->callAction('installPages');

    Queue::assertNothingPushed();
});

it('withholds the install from an admin who cannot manage plugins', function (): void {
    pagesGateCatalog();
    Queue::fake();
    $this->actingAs(pagesGateAdmin(['panel.access', 'settings.manage']));

    Livewire::test(ThemesPage::class)
        ->assertSee('Ask an administrator who can manage plugins')
        ->assertActionHidden('installPages');
});
