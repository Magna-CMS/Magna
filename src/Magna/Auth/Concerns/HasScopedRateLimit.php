<?php

declare(strict_types=1);

namespace Magna\Auth\Concerns;

use Illuminate\Support\Facades\Config;

/**
 * Scope checks and the effective per-minute rate limit shared by the two
 * credential models (ApiKey pairs and MagnaToken bearer tokens), so both read
 * `magna.token_rate_limit.*` the same way.
 *
 * @property string $scope
 * @property int|null $rate_limit_per_minute
 */
trait HasScopedRateLimit
{
    public function isDelivery(): bool
    {
        return $this->scope === 'delivery';
    }

    public function isManagement(): bool
    {
        return $this->scope === 'management';
    }

    public function effectiveRateLimit(): int
    {
        if ($this->rate_limit_per_minute !== null) {
            return $this->rate_limit_per_minute;
        }

        return $this->isManagement()
            ? Config::integer('magna.token_rate_limit.management', 120)
            : Config::integer('magna.token_rate_limit.delivery', 1000);
    }
}
