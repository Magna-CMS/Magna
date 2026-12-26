<?php

declare(strict_types=1);

namespace Magna\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Attaches hardened security headers to every response.
 * Admin-route CSP is handled by the AdminCspMiddleware stacked on top.
 */
class SecurityHeadersMiddleware
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // HSTS, Referrer-Policy and nosniff are defaults too: an earlier layer
        // (the Defence plugin's configurable headers) may already have set its
        // own, and this middleware runs last � overwriting would make those
        // settings silently inert.
        $this->setDefault($response, 'X-Content-Type-Options', 'nosniff');

        // DENY is the default, not a mandate: a response that already set
        // its own framing policy did so deliberately (the Pages builder
        // canvas frames itself same-origin) and appending over it here
        // would make that opt-in impossible — this middleware runs LAST.
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }
        $this->setDefault($response, 'Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // A floor CSP for every response that does not carry its own — the
        // admin panel's AdminCspMiddleware already sets a full policy, and a
        // theme that ships one keeps it. Deliberately narrow: object-src
        // blocks plugin/Flash-style embeds and base-uri stops an injected
        // <base> from re-rooting every relative URL on the page. script-src
        // is NOT set here — themes are free-form HTML and an inventory of
        // their script sources has to come first (owner decision).
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'");
        }

        // HSTS — only meaningful over HTTPS; harmless over HTTP in dev.
        $this->setDefault($response, 'Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        return $response;
    }

    private function setDefault(Response $response, string $header, string $value): void
    {
        if (! $response->headers->has($header)) {
            $response->headers->set($header, $value);
        }
    }
}
