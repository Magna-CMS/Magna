<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Magna\Errors\ErrorPagesServiceProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Magna answered every error with the framework's stock pages. The branded
 * ones live under src/Magna (a release carries no resources/views) and reach
 * Laravel through `view.paths`, the only input its error-view lookup keeps.
 */
beforeEach(function (): void {
    config(['app.debug' => false]);
});

function magnaRenderError(Throwable $e, string $uri = '/somewhere'): Response
{
    return app(ExceptionHandler::class)->render(Request::create($uri), $e);
}

it('renders the branded 404 page with a way home', function (): void {
    $response = magnaRenderError(new NotFoundHttpException);

    expect($response->getStatusCode())->toBe(404);

    expect((string) $response->getContent())
        ->toContain('Page not found')
        ->toContain('class="brand-name">Magna<')
        ->toContain('Back to home')
        ->not->toContain('Laravel');
});

it('serves the branded 404 for a route that does not exist', function (): void {
    $this->get('/this-route-does-not-exist-'.uniqid())
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertDontSee('Laravel');
});

it('brands every status the framework ships a page for', function (Throwable $e, int $status, string $title): void {
    $response = magnaRenderError($e);

    expect($response->getStatusCode())->toBe($status)
        ->and((string) $response->getContent())
        ->toContain(e($title))
        ->toContain('class="brand-name">Magna<')
        ->not->toContain('Laravel');
})->with([
    '403' => [new AccessDeniedHttpException, 403, 'Access denied'],
    '419' => [new TokenMismatchException, 419, 'Page expired'],
    '429' => [new HttpException(429), 429, 'Too many requests'],
    '500' => [new RuntimeException('secret internals'), 500, 'Something went wrong'],
    '503' => [new HttpException(503), 503, 'Back in a moment'],
    'other 4xx' => [new HttpException(405), 405, 'That request didn\'t work'],
]);

it('never shows the exception message of a 500 in production', function (): void {
    $body = (string) magnaRenderError(new RuntimeException('SQL password=hunter2'))->getContent();

    expect($body)->not->toContain('hunter2');
});

it('registers the core error directory as a view path', function (): void {
    $paths = array_map(static fn (string $path): string|false => realpath($path), config()->array('view.paths'));

    expect($paths)->toContain(realpath(base_path('src/Magna/Errors/resources/views')));
});

it('appends a view path idempotently, as a cached config replays it', function (): void {
    ErrorPagesServiceProvider::appendViewPath(config(), '/tmp/magna-error-views');
    ErrorPagesServiceProvider::appendViewPath(config(), '/tmp/magna-error-views');

    expect(array_count_values(config()->array('view.paths'))['/tmp/magna-error-views'])->toBe(1);
});
