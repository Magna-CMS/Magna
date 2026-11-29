<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Magna\Admin\Pages\MailSettingsPage;
use Magna\Admin\Pages\SettingsPage;
use Magna\Auth\Role;
use Magna\Settings\MailConfigurator;
use Magna\Settings\MailSettings;
use Magna\Users\User;

uses(RefreshDatabase::class);

/**
 * Regression: the mail driver chosen on the Email settings page did not take.
 *
 * Found live: the page showed "SMTP", the From fields saved, and the test send
 * reported 'The mail driver is "log", which does not send anything'. On an
 * install with no MAIL_MAILER in .env, Laravel's default is "log", so whatever
 * the page held never reached config('mail.default') on the next request.
 *
 * "The next request" is simulated the way a real one sees it: config back at
 * the framework default, then the boot-time fold SettingsServiceProvider runs.
 */
function mailAdmin(): User
{
    $user = User::factory()->create();
    $role = Role::factory()->create();
    $role->grant('panel.access', 'settings.manage');
    $user->assignRole($role);

    return $user;
}

function mailDefaultOnNextRequest(string $environmentDefault = 'log'): mixed
{
    // A fresh process: the framework's own default, nothing folded yet.
    config(['mail.default' => $environmentDefault, 'magna.mail.environment_default' => null]);
    app(MailConfigurator::class)->apply();

    return config('mail.default');
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('magna'));
    $this->actingAs(mailAdmin());
});

it('takes a driver with no host from the Settings page', function (): void {
    Livewire::test(SettingsPage::class)
        ->set('data.driver', 'sendmail')
        ->call('save')
        ->assertHasNoErrors();

    expect(MailSettings::get()->driver)->toBe('sendmail')
        ->and(mailDefaultOnNextRequest())->toBe('sendmail');
});

it('takes SMTP to a real relay from the Settings page', function (): void {
    Livewire::test(SettingsPage::class)
        ->set('data.driver', 'smtp')
        ->set('data.host', 'smtp.relay.test')
        ->set('data.port', 587)
        ->call('save')
        ->assertHasNoErrors();

    expect(mailDefaultOnNextRequest())->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.relay.test');
});

it('takes SMTP to the server\'s own mail service on localhost', function (): void {
    Livewire::test(SettingsPage::class)
        ->set('data.driver', 'smtp')
        ->set('data.host', 'localhost')
        ->set('data.port', 25)
        ->call('save')
        ->assertHasNoErrors();

    expect(mailDefaultOnNextRequest())->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('localhost');
});

it('still leaves an environment that already sends mail alone when the host is the untouched localhost', function (): void {
    config(['mail.mailers.smtp.host' => 'env-relay.test']);

    // "Save all settings" persists the mail defaults even when only another
    // section was edited; a site relaying through .env must keep doing so.
    Livewire::test(SettingsPage::class)->call('save')->assertHasNoErrors();

    expect(mailDefaultOnNextRequest(environmentDefault: 'smtp'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('env-relay.test');
});

it('judges by the environment the process booted with, not by its own earlier answer', function (): void {
    // First boot folds a real relay over an environment that sends nothing.
    $settings = MailSettings::get();
    $settings->driver = 'smtp';
    $settings->host = 'smtp.relay.test';
    $settings->save();
    mailDefaultOnNextRequest();

    // In the same process the administrator switches to the local service.
    $settings->host = 'localhost';
    $settings->save();
    app(MailConfigurator::class)->apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('localhost');
});

it('takes the driver from the dedicated Email page too', function (): void {
    Livewire::test(MailSettingsPage::class)
        ->set('data.driver', 'sendmail')
        ->call('save')
        ->assertHasNoErrors();

    expect(mailDefaultOnNextRequest())->toBe('sendmail');
});
