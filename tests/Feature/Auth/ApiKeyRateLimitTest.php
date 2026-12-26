<?php

declare(strict_types=1);

use Magna\Auth\ApiKey;

it('falls back to the configured management rate limit', function (): void {
    config()->set('magna.token_rate_limit.management', 45);

    expect((new ApiKey(['scope' => 'management']))->effectiveRateLimit())->toBe(45);
});

it('falls back to the configured delivery rate limit', function (): void {
    config()->set('magna.token_rate_limit.delivery', 777);

    expect((new ApiKey(['scope' => 'delivery']))->effectiveRateLimit())->toBe(777);
});

it('prefers the per-key rate limit over the configured default', function (): void {
    config()->set('magna.token_rate_limit.management', 45);

    $key = new ApiKey(['scope' => 'management', 'rate_limit_per_minute' => 9]);

    expect($key->effectiveRateLimit())->toBe(9);
});

it('keeps the shipped defaults when nothing is configured', function (): void {
    config()->set('magna.token_rate_limit', null);

    expect((new ApiKey(['scope' => 'management']))->effectiveRateLimit())->toBe(120)
        ->and((new ApiKey(['scope' => 'delivery']))->effectiveRateLimit())->toBe(1000);
});
