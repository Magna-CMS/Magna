<?php

declare(strict_types=1);

namespace Magna\Auth;

use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Magna\Auth\Concerns\HasScopedRateLimit;

/**
 * Extended Sanctum token model adding scope, per-token rate limit, and
 * a typed expiry check used by MagnaApiMiddleware.
 *
 * @property string $scope
 * @property int|null $rate_limit_per_minute
 * @property Carbon|null $expires_at
 */
class MagnaToken extends PersonalAccessToken
{
    use HasScopedRateLimit;

    protected $table = 'personal_access_tokens';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'abilities' => 'json',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
