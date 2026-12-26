<?php

declare(strict_types=1);

use Magna\Auth\ApiKey;

it('keeps the historical defaults when no config is set', function (): void {
    expect((new ApiKey(['scope' => 'management']))->effectiveRateLimit())->toBe(120)
        ->and((new ApiKey(['scope' => 'delivery']))->effectiveRateLimit())->toBe(1000);
});

it('reads the shared token_rate_limit config for a key pair', function (): void {
    config([
        'magna.token_rate_limit.management' => 7,
        'magna.token_rate_limit.delivery' => 9,
    ]);

    expect((new ApiKey(['scope' => 'management']))->effectiveRateLimit())->toBe(7)
        ->and((new ApiKey(['scope' => 'delivery']))->effectiveRateLimit())->toBe(9);
});

it('prefers an explicit per-key limit over config', function (): void {
    config(['magna.token_rate_limit.management' => 7]);

    $key = new ApiKey(['scope' => 'management']);
    $key->rate_limit_per_minute = 33;

    expect($key->effectiveRateLimit())->toBe(33);
});
