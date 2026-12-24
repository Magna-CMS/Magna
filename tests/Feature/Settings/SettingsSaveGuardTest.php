<?php

declare(strict_types=1);

/**
 * A save writes what the caller changed, and nothing it never read.
 *
 * `new XSettings` and `app(XSettings::class)` hand back class defaults, and
 * save() used to write every public property. One maintenance command that set
 * a single field that way replaced a live site's sign-in, payment and filing
 * credentials with nulls, without an error. These tests pin both halves of the
 * guard: an object that was never loaded may not overwrite a saved group, and
 * a loaded one only writes the fields that changed on it.
 */

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Magna\Audit\AuditLog;
use Magna\Settings\Events\SettingsSaved;
use Magna\Settings\Exceptions\SettingsNotLoadedException;
use Magna\Settings\MailSettings;
use Magna\Settings\Setting;
use Magna\Settings\SettingsCache;

beforeEach(function (): void {
    Cache::flush();
});

function storeMailSettings(): void
{
    $settings = MailSettings::get();
    $settings->host = 'smtp.example.test';
    $settings->username = 'postmaster';
    $settings->password = 'super-secret';
    $settings->save();
}

/** The column exactly as stored, so a re-encrypted secret counts as a write. */
function rawMailValue(string $key): mixed
{
    return DB::table('settings')->where('group', 'mail')->where('key', $key)->value('value');
}

/** @return array<string, mixed> */
function rawMailRows(): array
{
    return DB::table('settings')->where('group', 'mail')->orderBy('key')->pluck('value', 'key')->all();
}

it('never blanks a saved group from an object that was not loaded', function (Closure $make): void {
    storeMailSettings();
    $before = rawMailRows();

    /** @var MailSettings $settings */
    $settings = $make();
    $settings->from_name = 'Changed';

    $refusal = null;

    try {
        $settings->save();
    } catch (SettingsNotLoadedException $e) {
        $refusal = $e->getMessage();
    }

    // The data first: whatever save() does, the stored values must survive it.
    expect(MailSettings::get()->password)->toBe('super-secret')
        ->and(rawMailRows())->toBe($before)
        ->and($refusal)->toContain('MailSettings::get()');
})->with([
    'new' => [fn (): MailSettings => new MailSettings],
    'container' => [fn (): MailSettings => app(MailSettings::class)],
]);

it('leaves no audit entry and no event behind a refused save', function (): void {
    storeMailSettings();
    $entries = AuditLog::query()->count();
    Event::fake([SettingsSaved::class]);

    rescue(fn () => (new MailSettings)->save(), report: false);

    expect(AuditLog::query()->count())->toBe($entries);
    Event::assertNotDispatched(SettingsSaved::class);
});

it('still saves an unloaded object when the group has no rows yet', function (): void {
    $settings = new MailSettings;
    $settings->host = 'smtp.first.test';
    $settings->password = 'first-secret';
    $settings->save();

    $loaded = MailSettings::get();

    expect($loaded->host)->toBe('smtp.first.test')
        ->and($loaded->password)->toBe('first-secret');

    // The object now knows what is stored, so it may go on being used.
    $settings->host = 'smtp.second.test';
    $settings->save();

    expect(MailSettings::get()->host)->toBe('smtp.second.test')
        ->and(MailSettings::get()->password)->toBe('first-secret');
});

it('writes a row for every field the first time, defaults included', function (): void {
    MailSettings::get()->save();

    expect(array_keys(rawMailRows()))->toEqualCanonicalizing(array_keys((new MailSettings)->toArray()));
});

it('adds the row a newer class version introduced without touching the rest', function (): void {
    storeMailSettings();
    Setting::query()->where('group', 'mail')->where('key', 'from_name')->delete();
    app(SettingsCache::class)->forget('mail');
    $password = rawMailValue('password');

    $settings = MailSettings::get();
    $settings->host = 'smtp.other.test';
    $settings->save();

    expect(rawMailValue('from_name'))->not->toBeNull()
        ->and(rawMailValue('password'))->toBe($password);
});

it('does not rewrite a secret when another field is saved', function (): void {
    storeMailSettings();
    $stored = rawMailValue('password');

    $settings = MailSettings::get();
    $settings->host = 'smtp.other.test';
    $settings->save();

    expect(rawMailValue('password'))->toBe($stored)
        ->and(MailSettings::get()->host)->toBe('smtp.other.test')
        ->and(MailSettings::get()->password)->toBe('super-secret');
});

it('keeps a secret it could not decrypt, so restoring the key restores the value', function (): void {
    storeMailSettings();
    Setting::query()->where('group', 'mail')->where('key', 'password')->update(['value' => json_encode('written-under-another-key')]);
    app(SettingsCache::class)->forget('mail');
    $stored = rawMailValue('password');

    $settings = MailSettings::get();
    expect($settings->password)->toBeNull();

    $settings->host = 'smtp.other.test';
    $settings->save();

    expect(rawMailValue('password'))->toBe($stored);
});

it('can still clear a value on purpose', function (): void {
    storeMailSettings();

    $settings = MailSettings::get();
    $settings->password = null;
    $settings->save();

    expect(MailSettings::get()->password)->toBeNull();
});

it('keeps both changes when two loaded objects save over each other', function (): void {
    storeMailSettings();

    $first = MailSettings::get();
    $second = MailSettings::get();

    $first->password = 'rotated-secret';
    $first->save();

    $second->host = 'smtp.second.test';
    $second->save();

    expect(MailSettings::get()->password)->toBe('rotated-secret')
        ->and(MailSettings::get()->host)->toBe('smtp.second.test');

    // And a second save of the first object does not replay its earlier one.
    $second->password = 'rotated-again';
    $second->save();
    $first->username = 'someone-else';
    $first->save();

    expect(MailSettings::get()->password)->toBe('rotated-again')
        ->and(MailSettings::get()->username)->toBe('someone-else');
});

it('writes a change again after the transaction holding it was rolled back', function (): void {
    storeMailSettings();
    $settings = MailSettings::get();
    $settings->password = 'rotated-secret';

    rescue(fn () => DB::transaction(function () use ($settings): void {
        $settings->save();

        throw new RuntimeException('the rest of the transaction failed');
    }), report: false);

    expect(MailSettings::get()->password)->toBe('super-secret');

    $settings->save();

    expect(MailSettings::get()->password)->toBe('rotated-secret');
});

it('survives a snapshot older than the rows it describes', function (): void {
    // Rows restored from a backup behind a cached, still empty, snapshot.
    $settings = MailSettings::get();
    Setting::query()->create(['group' => 'mail', 'key' => 'host', 'value' => 'smtp.restored.test']);

    $settings->username = 'postmaster';
    $settings->save();

    expect(MailSettings::get()->host)->toBe('smtp.restored.test')
        ->and(MailSettings::get()->username)->toBe('postmaster');
});

it('audits, announces and refreshes the cache on every save, with secrets masked', function (): void {
    storeMailSettings();
    Event::fake([SettingsSaved::class]);

    $settings = MailSettings::get();
    $settings->host = 'smtp.other.test';
    $settings->password = 'rotated-secret';
    $settings->save();

    $log = AuditLog::query()->where('action', 'settings.changed')->latest('id')->first();

    expect($log?->before['host'])->toBe('smtp.example.test')
        ->and($log?->after['host'])->toBe('smtp.other.test')
        ->and($log?->after['password'])->toBe('[secret]')
        ->and(json_encode($log?->toArray()))->not->toContain('rotated-secret');

    Event::assertDispatched(SettingsSaved::class, fn (SettingsSaved $e): bool => $e->group === 'mail');
    expect(MailSettings::get()->host)->toBe('smtp.other.test');
});

it('does not expose its bookkeeping through toArray', function (): void {
    storeMailSettings();

    expect(array_keys(MailSettings::get()->toArray()))->toBe(array_keys((new MailSettings)->toArray()));
});

it('keeps unloaded objects usable as read-only fallbacks', function (): void {
    storeMailSettings();

    expect((new MailSettings)->host)->toBe('localhost')
        ->and((new MailSettings)->toArray(maskSecrets: true)['password'])->toBe('[secret]');
});
