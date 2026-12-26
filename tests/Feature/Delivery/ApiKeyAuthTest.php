<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Magna\Auth\ApiKey;
use Magna\Auth\ApiKeyService;
use Magna\Users\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * @return array{0: array<string, string>, 1: ApiKey}
 */
function apiKeyHeaders(string $scope, array $extra = []): array
{
    $creator = User::factory()->create();
    $made = app(ApiKeyService::class)->generate(['name' => 'test', 'scope' => $scope] + $extra, $creator);

    return [['X-Magna-Key' => $made['key'], 'X-Magna-Secret' => $made['secret']], $made['record']];
}

it('accepts a delivery key on a delivery route', function (): void {
    [$headers] = apiKeyHeaders('delivery');

    $response = $this->getJson('/api/v1/content/unknown', $headers);

    expect($response->getStatusCode())->not->toBe(401)->not->toBe(403);
});

it('rejects a delivery route with no credentials', function (): void {
    $this->getJson('/api/v1/content/unknown')->assertUnauthorized();
});

it('rejects a forged secret', function (): void {
    [$headers] = apiKeyHeaders('delivery');
    $headers['X-Magna-Secret'] = str_repeat('a', 64);

    $this->getJson('/api/v1/content/unknown', $headers)->assertUnauthorized();
});

it('rejects a key without its secret', function (): void {
    [$headers] = apiKeyHeaders('delivery');
    unset($headers['X-Magna-Secret']);

    $this->getJson('/api/v1/content/unknown', $headers)->assertUnauthorized();
});

it('rejects revoked and expired keys', function (): void {
    [$revoked, $record] = apiKeyHeaders('delivery');
    $record->update(['is_active' => false]);
    $this->getJson('/api/v1/content/unknown', $revoked)->assertUnauthorized();

    [$expired] = apiKeyHeaders('delivery', ['expires_at' => now()->subMinute()]);
    $this->getJson('/api/v1/content/unknown', $expired)->assertUnauthorized();
});

it('keeps scopes exact in both directions', function (): void {
    [$mgmt] = apiKeyHeaders('management');
    [$del] = apiKeyHeaders('delivery');

    $this->getJson('/api/v1/content/unknown', $mgmt)->assertForbidden();
    $this->getJson('/api/v1/openapi.json', $del)->assertForbidden();
});

it('accepts a management key on a management route', function (): void {
    [$mgmt] = apiKeyHeaders('management');

    expect($this->getJson('/api/v1/openapi.json', $mgmt)->getStatusCode())->not->toBe(401)->not->toBe(403);
});

it('still accepts a Sanctum bearer token on delivery routes', function (): void {
    $user = User::factory()->create();
    $result = $user->createToken('del', ['delivery'], now()->addDay());
    $result->accessToken->forceFill(['scope' => 'delivery'])->save();

    $response = $this->getJson('/api/v1/content/unknown', ['Authorization' => 'Bearer '.$result->plainTextToken]);

    expect($response->getStatusCode())->not->toBe(401)->not->toBe(403);
});
