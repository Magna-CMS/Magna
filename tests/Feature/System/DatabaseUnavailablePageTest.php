<?php

declare(strict_types=1);

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Magna\Errors\DatabaseConnectionFailure;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * MariaDB went down in production and every visitor got a bare 500. An
 * unreachable database now answers 503 + Retry-After with a page that says
 * what happened, names nothing about the connection, and depends on nothing
 * that is down with it.
 */
function magnaConnectionRefused(): QueryException
{
    return new QueryException(
        'mysql',
        'select * from settings',
        [],
        new PDOException('SQLSTATE[HY000] [2002] Connection refused', 2002),
    );
}

function magnaPdoWithInfo(string $message, string $state, int $code): PDOException
{
    $e = new PDOException($message);
    $e->errorInfo = [$state, $code, $message];

    return $e;
}

beforeEach(function (): void {
    config(['app.debug' => false]);
});

it('answers an unreachable database with the 503 page and Retry-After', function (): void {
    Route::get('/_test/db-down', static fn () => throw magnaConnectionRefused());

    $response = $this->get('/_test/db-down');

    $response->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertSee('Can&#039;t reach the database', false)
        ->assertSee('try again in a minute')
        ->assertDontSee('Laravel')
        ->assertDontSee('select * from settings')
        ->assertDontSee('Connection refused')
        ->assertDontSee('mysql');
});

it('answers a JSON client with a JSON 503', function (): void {
    $request = Request::create('/api/entries', server: ['HTTP_ACCEPT' => 'application/json']);

    $response = app(ExceptionHandler::class)->render($request, magnaConnectionRefused());

    expect($response->getStatusCode())->toBe(503)
        ->and($response->headers->get('Retry-After'))->toBe('60')
        ->and(json_decode((string) $response->getContent(), true))
        ->toBe(['message' => 'Service temporarily unavailable.']);
});

it('leaves debug mode to the framework so developers keep the trace', function (): void {
    config(['app.debug' => true]);

    $response = app(ExceptionHandler::class)->render(Request::create('/'), magnaConnectionRefused());

    // Status and header, not page text: the debug page quotes this file's
    // source, which contains the branded page's wording.
    expect($response->getStatusCode())->toBe(500)
        ->and($response->headers->has('Retry-After'))->toBeFalse()
        ->and((string) $response->getContent())->toContain('QueryException');
});

it('keeps an ordinary query error a 500', function (): void {
    $error = new QueryException('mysql', 'select * from nope', [], magnaPdoWithInfo(
        "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'nope' doesn't exist",
        '42S02',
        1146,
    ));

    $response = app(ExceptionHandler::class)->render(Request::create('/'), $error);

    expect($response->getStatusCode())->toBe(500);
});

it('recognises connection-level failures only', function (Throwable $e, bool $expected): void {
    expect(DatabaseConnectionFailure::matches($e))->toBe($expected);
})->with([
    'mysql refused' => [fn (): Throwable => magnaConnectionRefused(), true],
    'mysql access denied' => [fn (): Throwable => new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'x'@'y'", 1045), true],
    'mysql unknown database' => [fn (): Throwable => new PDOException("SQLSTATE[HY000] [1049] Unknown database 'magna'", 1049), true],
    'mysql gone away' => [fn (): Throwable => magnaPdoWithInfo('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away', 'HY000', 2006), true],
    'pgsql refused' => [fn (): Throwable => new PDOException('SQLSTATE[08006] [7] connection to server failed'), true],
    'sqlite missing file' => [fn (): Throwable => new PDOException('SQLSTATE[HY000] [14] unable to open database file', 14), true],
    'wrapped in a runtime exception' => [fn (): Throwable => new RuntimeException('boot failed', 0, magnaConnectionRefused()), true],
    'missing table' => [fn (): Throwable => magnaPdoWithInfo("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x'", '42S02', 1146), false],
    'syntax error' => [fn (): Throwable => magnaPdoWithInfo('SQLSTATE[42000]: Syntax error or access violation: 1064', '42000', 1064), false],
    'unrelated' => [fn (): Throwable => new RuntimeException('nope'), false],
]);
