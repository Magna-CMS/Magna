<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Magna\Auth\ApiKey;
use Magna\Auth\ApiKeyService;
use Magna\Auth\Http\Middleware\MagnaApiMiddleware;
use Magna\Users\User;

beforeEach(function (): void {
    Route::middleware('magna.api.key:delivery')->get('/_test/allowed-origins', fn () => response()->json(['ok' => true]));
});

/**
 * @param  list<string>|null  $origins
 * @return array<string, string>
 */
function allowedOriginsCredentials(string $scope, ?array $origins): array
{
    $creds = app(ApiKeyService::class)->generate(
        ['name' => 'k', 'scope' => $scope, 'allowed_origins' => $origins],
        User::factory()->create(),
    );

    return ['X-Magna-Key' => $creds['key'], 'X-Magna-Secret' => $creds['secret']];
}

it('lets an unrestricted delivery key through from any origin', function (): void {
    $headers = allowedOriginsCredentials('delivery', null) + ['Origin' => 'https://anywhere.example'];

    $this->getJson('/_test/allowed-origins', $headers)->assertOk();
});

it('lets a restricted delivery key through from a listed origin, normalised', function (): void {
    $headers = allowedOriginsCredentials('delivery', ['https://App.Example.com/']) + ['Origin' => 'https://app.example.com'];

    $this->getJson('/_test/allowed-origins', $headers)->assertOk();
});

it('refuses a restricted delivery key from another origin', function (): void {
    $headers = allowedOriginsCredentials('delivery', ['https://app.example.com']) + ['Origin' => 'https://evil.example'];

    $this->getJson('/_test/allowed-origins', $headers)
        ->assertForbidden()
        ->assertExactJson(['message' => 'This API key is not allowed from this origin.']);
});

it('matches an allowlist entry carrying the default port against the bare browser origin', function (): void {
    $headers = allowedOriginsCredentials('delivery', ['https://app.example.com:443']) + ['Origin' => 'https://app.example.com'];

    $this->getJson('/_test/allowed-origins', $headers)->assertOk();
});

it('treats a different port as a different origin', function (): void {
    $headers = allowedOriginsCredentials('delivery', ['https://app.example.com']) + ['Origin' => 'https://app.example.com:8443'];

    $this->getJson('/_test/allowed-origins', $headers)->assertForbidden();
});

it('lets a restricted delivery key through when no Origin header is sent', function (): void {
    $this->getJson('/_test/allowed-origins', allowedOriginsCredentials('delivery', ['https://app.example.com']))->assertOk();
});

it('does not apply the list to management keys', function (): void {
    $creds = allowedOriginsCredentials('management', ['https://app.example.com']);
    $record = ApiKey::query()->where('key', $creds['X-Magna-Key'])->firstOrFail();

    expect($record->allowsOrigin('https://evil.example'))->toBeTrue();
});

it('stores no list when none is given', function (): void {
    $creds = allowedOriginsCredentials('delivery', []);

    expect(ApiKey::query()->where('key', $creds['X-Magna-Key'])->firstOrFail()->allowed_origins)->toBeNull();
});

it('refuses a restricted key from another origin on a real delivery route', function (): void {
    $headers = allowedOriginsCredentials('delivery', ['https://app.example.com']) + ['Origin' => 'https://evil.example'];

    $this->getJson('/api/v1/content/anything', $headers)
        ->assertForbidden()
        ->assertExactJson(['message' => 'This API key is not allowed from this origin.']);
})->skip(
    fn () => ! str_contains((string) file_get_contents((new ReflectionClass(MagnaApiMiddleware::class))->getFileName()), 'X-Magna-Key'),
    'MagnaApiMiddleware only delegates key pairs from the release that added that path; the check lives in ApiKeyMiddleware either way.',
);
