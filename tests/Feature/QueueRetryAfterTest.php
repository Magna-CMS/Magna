<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @return array<string, int> class => declared $timeout
 */
function declaredJobTimeouts(): array
{
    $timeouts = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src', FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());
        if (! str_contains($source, 'ShouldQueue') || ! str_contains($source, '$timeout')) {
            continue;
        }

        if (preg_match('/^namespace\s+([^;]+);/m', $source, $ns) !== 1 || preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $source, $cls) !== 1) {
            continue;
        }

        $class = $ns[1].'\\'.$cls[1];
        if (! class_exists($class) || ! is_subclass_of($class, ShouldQueue::class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);
        if ($reflection->hasProperty('timeout')) {
            $default = $reflection->getProperty('timeout')->getDefaultValue();
            if (is_int($default)) {
                $timeouts[$class] = $default;
            }
        }
    }

    return $timeouts;
}

it('finds the long-running jobs by reflection', function (): void {
    expect(max(declaredJobTimeouts()))->toBeGreaterThanOrEqual(1800);
});

it('keeps every queue connection retry_after above the longest job timeout', function (): void {
    $longest = max(declaredJobTimeouts());

    foreach (['database', 'redis', 'beanstalkd'] as $connection) {
        expect(config("queue.connections.{$connection}.retry_after"))
            ->toBeGreaterThan($longest, "queue.connections.{$connection}.retry_after must exceed the longest job timeout ({$longest}s)");
    }
});
