<?php

declare(strict_types=1);

namespace Magna\Errors;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Throwable;

/**
 * The answer a request gets while the database cannot be reached.
 *
 * A 503 with Retry-After, because the condition is temporary and says so to
 * browsers, crawlers and uptime monitors alike; a bare 500 told all of them
 * the site was broken. The page names no host, user, driver or query: it is
 * shown to anyone who visits.
 *
 * Nothing here may touch the database, the session, the cache or a setting,
 * since any of them can be database-backed and is down with it. The view is
 * a static template rendered straight from the view factory, and if even
 * that fails the response falls back to a fixed string rather than letting a
 * second exception replace the first.
 */
final class DatabaseUnavailableResponse
{
    public const RETRY_AFTER_SECONDS = 60;

    /**
     * For the exception handler's render callbacks: null leaves every other
     * exception, and every exception in debug mode, to the default handling.
     */
    public static function forException(Throwable $e, Request $request, bool $debug): JsonResponse|Response|null
    {
        if ($debug || ! DatabaseConnectionFailure::matches($e)) {
            return null;
        }

        return self::make($request);
    }

    public static function make(Request $request): JsonResponse|Response
    {
        $headers = [
            'Retry-After' => (string) self::RETRY_AFTER_SECONDS,
            'Cache-Control' => 'no-store',
        ];

        if ($request->is('api/*') || $request->expectsJson()) {
            return new JsonResponse(['message' => 'Service temporarily unavailable.'], 503, $headers);
        }

        try {
            $html = View::make('magna-errors::database-unavailable')->render();
        } catch (Throwable) {
            $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Temporarily unavailable</title></head>'
                .'<body><h1>Can&rsquo;t reach the database</h1><p>Please try again in a minute.</p></body></html>';
        }

        return new Response($html, 503, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
