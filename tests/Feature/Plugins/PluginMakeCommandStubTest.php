<?php

declare(strict_types=1);

use Magna\MagnaServiceProvider;
use Magna\Plugins\Commands\PluginMakeCommand;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @param  list<mixed>  $args
 */
function pluginMakeStub(string $method, array $args): string
{
    $command = new PluginMakeCommand;
    $reflection = new ReflectionMethod($command, $method);

    /** @var string */
    return $reflection->invoke($command, ...$args);
}

it('scaffolds the compat floor from the running core version', function (): void {
    [$major, $minor] = explode('.', MagnaServiceProvider::VERSION);

    /** @var array{compat: array{magna: string}} $manifest */
    $manifest = json_decode(pluginMakeStub('stubManifest', ['acme/demo', 'Acme\\Demo', 'DemoPlugin']), true);

    expect($manifest['compat']['magna'])->toBe("^{$major}.{$minor}");
});

it('asserts the running core version in the scaffolded manifest test, so a ^major.minor floor passes', function (): void {
    $test = pluginMakeStub('stubManifestTest', ['Acme\\Demo']);

    expect($test)
        ->toContain("isCompatibleWith('".MagnaServiceProvider::VERSION."')")
        ->not->toContain("isCompatibleWith('1.0.0')");
});
