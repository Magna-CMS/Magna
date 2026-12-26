<?php

declare(strict_types=1);

namespace Magna\Install\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Magna\Install\Installer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Once installed, the installer no longer exists: its routes 404. An
 * exposed installer on a live site is a takeover vector — this guard is
 * security-critical.
 */
class EnsureNotInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Installer::isInstalled(), 404);

        // An explicit MAGNA_INSTALLED=false must not reopen the installer on a
        // database that already has users. Only that override case touches
        // the database; the normal pre-install path stays free of it.
        abort_if(config('magna.installed_override') !== null && Installer::hasAccounts(), 404);

        return $next($request);
    }
}
