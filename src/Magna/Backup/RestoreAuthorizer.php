<?php

declare(strict_types=1);

namespace Magna\Backup;

use Illuminate\Support\Facades\Gate;
use Magna\Users\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The hard gate on anything that overwrites the live database and files.
 *
 * Filament's ->visible() closures only hide a button; a Livewire call to the
 * action still reaches its ->action() closure. Every restore entry point
 * therefore re-runs this check on the server: the backup.restore permission
 * AND the real super-admin flag, never one without the other.
 */
final class RestoreAuthorizer
{
    public static function permitted(): bool
    {
        $user = User::current();

        return $user !== null && $user->isSuperAdmin() && $user->can('backup.restore');
    }

    /**
     * @throws HttpException 403 when the acting user may not restore
     */
    public static function authorize(): void
    {
        Gate::authorize('backup.restore');

        abort_unless(User::current()?->isSuperAdmin() === true, 403, 'Only a super admin can restore a backup.');
    }
}
