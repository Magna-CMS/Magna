<?php

declare(strict_types=1);

use Magna\Backup\RestoreService;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

/**
 * The psql restore command has to reach the server the app is configured
 * for, so the connection's port must be passed through (not only the host).
 *
 * @return list<string>
 */
function pgsqlRestoreArguments(): array
{
    $method = new ReflectionMethod(RestoreService::class, 'pgsqlRestoreProcess');

    /** @var Process $process */
    $process = $method->invoke(new RestoreService, 'pgsql', '/tmp/dump.sql');

    return array_map(
        static fn (string $part): string => trim($part, "\"'"),
        preg_split('/\s+/', $process->getCommandLine()) ?: [],
    );
}

it('passes the configured port to psql', function (): void {
    config()->set('database.connections.pgsql.host', 'db.internal');
    config()->set('database.connections.pgsql.port', 6543);

    $args = pgsqlRestoreArguments();

    expect($args)->toContain('-p')
        ->and($args[array_search('-p', $args, true) + 1])->toBe('6543');
});

it('defaults the psql port to 5432 when none is configured', function (): void {
    config()->set('database.connections.pgsql.port', null);

    $args = pgsqlRestoreArguments();

    expect($args[array_search('-p', $args, true) + 1])->toBe('5432');
});
