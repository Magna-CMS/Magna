<?php

declare(strict_types=1);

namespace Magna\Auth\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;

/**
 * Behaviour shared by the two API credential models (ApiKey, MagnaToken):
 * a delivery/management scope, an optional expiry and a per-minute rate
 * limit that falls back to the configured defaults.
 *
 * @property string $scope
 * @property int|null $rate_limit_per_minute
 * @property Carbon|null $expires_at
 */
trait HasScopedCredential
{
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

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
