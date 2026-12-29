<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Magna\Auth\Http\Middleware\SecurityHeadersMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

uses(TestCase::class);

/** @param  array<string, string>  $preset */
function runSecurityHeaders(array $preset): Response
{
    return (new SecurityHeadersMiddleware)->handle(
        Request::create('/'),
        fn (): Response => new Response('ok', 200, $preset),
    );
}

it('supplies HSTS, Referrer-Policy and nosniff when the response lacks them', function (): void {
    $response = runSecurityHeaders([]);

    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('keeps values an earlier layer already set', function (): void {
    $response = runSecurityHeaders([
        'Strict-Transport-Security' => 'max-age=63072000; includeSubDomains; preload',
        'Referrer-Policy' => 'no-referrer',
        'X-Content-Type-Options' => 'nosniff, nosniff',
    ]);

    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=63072000; includeSubDomains; preload')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff, nosniff');
});
