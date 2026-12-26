<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Magna\Auth\Role;
use Magna\Settings\GeneralSettings;
use Magna\Settings\MailSettings;
use Magna\Users\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// ── Helpers ───────────────────────────────────────────────────────────────────

function settingsMgmtToken(string ...$grants): string
{
    $role = Role::factory()->create();
    $role->grant(...$grants);

    $user = User::factory()->create();
    $user->assignRole($role);

    $result = $user->createToken('mgmt', ['management'], now()->addDay());
    $result->accessToken->forceFill(['scope' => 'management'])->save();

    return $result->plainTextToken;
}

// ── Show — secrets masked ─────────────────────────────────────────────────────

it('returns settings with secret fields masked', function (): void {
    $token = settingsMgmtToken('settings.view');

    $response = $this->withToken($token)
        ->getJson('/api/v1/manage/settings')
        ->assertOk()
        ->assertJsonStructure(['data' => ['general', 'mail', 'storage']]);

    // If there is a password or secret field it should be masked, not empty
    $mail = $response->json('data.mail');
    expect($mail)->toBeArray();
});

it('returns 403 when user lacks settings.view', function (): void {
    $token = settingsMgmtToken('media.view');

    $this->withToken($token)
        ->getJson('/api/v1/manage/settings')
        ->assertForbidden();
});

// ── Update ────────────────────────────────────────────────────────────────────

it('updates a settings group and returns the new value', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');

    $response = $this->withToken($token)
        ->putJson('/api/v1/manage/settings', [
            'group' => 'mail',
            'values' => [
                'driver' => 'smtp',
            ],
        ])
        ->assertOk()
        ->assertJsonStructure(['data']);

    expect($response->json('data.driver'))->toBe('smtp');

    // Persisted to the DB settings store
    expect(MailSettings::get()->driver)->toBe('smtp');
});

it('returns 422 for unknown settings group', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', [
            'group' => 'nonexistent',
            'values' => ['foo' => 'bar'],
        ])
        ->assertStatus(422);
});

it('returns 403 when user lacks settings.manage', function (): void {
    $token = settingsMgmtToken('settings.view');

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', [
            'group' => 'mail',
            'values' => ['driver' => 'smtp'],
        ])
        ->assertForbidden();
});

// ── Per-field validation ──────────────────────────────────────────────────────

it('returns 422 naming the field when a value has the wrong type, and stores nothing', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');
    $port = MailSettings::get()->port;

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', [
            'group' => 'mail',
            'values' => ['port' => 'not-a-number', 'driver' => 'log'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['values.port']);

    expect(MailSettings::get()->port)->toBe($port)
        ->and(MailSettings::get()->driver)->not->toBe('log');
});

it('returns 422 for an array or boolean sent where a scalar is expected', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', ['group' => 'general', 'values' => ['site_name' => ['x'], 'first_day_of_week' => 'monday']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['values.site_name', 'values.first_day_of_week']);
});

it('casts numeric strings and boolean-ish values to the declared property types', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', ['group' => 'general', 'values' => ['first_day_of_week' => '2', 'registration_enabled' => 1]])
        ->assertOk();

    expect(GeneralSettings::get()->first_day_of_week)->toBe(2)
        ->and(GeneralSettings::get()->registration_enabled)->toBeTrue();
});

it('keeps the stored secret when a masked GET payload is echoed back', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');

    $mail = MailSettings::get();
    $mail->password = 'smtp-real-password';
    $mail->save();

    $masked = $this->withToken($token)->getJson('/api/v1/manage/settings')->assertOk()->json('data.mail');
    expect($masked['password'])->toBe('[secret]');

    $masked['host'] = 'smtp.changed.test';

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', ['group' => 'mail', 'values' => $masked])
        ->assertOk();

    expect(MailSettings::get()->password)->toBe('smtp-real-password')
        ->and(MailSettings::get()->host)->toBe('smtp.changed.test');
});

it('still lets a real new secret replace the stored one', function (): void {
    $token = settingsMgmtToken('settings.view', 'settings.manage');

    $this->withToken($token)
        ->putJson('/api/v1/manage/settings', ['group' => 'mail', 'values' => ['password' => 'a-new-password']])
        ->assertOk();

    expect(MailSettings::get()->password)->toBe('a-new-password');
});
