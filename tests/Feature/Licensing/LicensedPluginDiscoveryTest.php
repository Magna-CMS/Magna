<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Magna\Plugins\PluginDiscovery;
use Magna\Plugins\PluginRecord;
use Symfony\Component\Filesystem\Filesystem;

uses(RefreshDatabase::class);

/**
 * A licence-installed plugin lives under the plugins root with no Composer
 * wiring. plugin:list could not see it and plugin:doctor warned "Enabled but
 * no longer discovered" for a plugin that booted fine.
 */
beforeEach(function (): void {
    $this->root = storage_path('framework/testing/plugins-dev-'.uniqid());
    config(['magna.plugins.dev_path' => $this->root]);
    $this->dir = $this->root.'/acme/licensed-widget';
    mkdir($this->dir, 0777, true);
    file_put_contents($this->dir.'/magna.json', json_encode(licensedManifest()));
});

afterEach(function (): void {
    (new Filesystem)->remove($this->root);
});

function licensedManifest(): array
{
    return [
        'name' => 'acme/licensed-widget', 'displayName' => 'Licensed Widget', 'description' => 'x',
        'version' => '2.0.0', 'author' => 'Acme', 'license' => 'proprietary',
        'compat' => ['magna' => '^1.0'], 'entry' => 'Acme\\LicensedWidget\\WidgetPlugin', 'permissions' => [],
    ];
}

function licensedRecord(string $dir, bool $licensed = true): PluginRecord
{
    return PluginRecord::query()->create([
        'name' => 'acme/licensed-widget',
        'display_name' => 'Licensed Widget',
        'version' => '2.0.0',
        'base_path' => $dir,
        'manifest' => licensedManifest(),
        'enabled' => true,
        'requires_license' => $licensed,
    ]);
}

function discoveredNames(): array
{
    // Empty base path: no vendor/composer wiring, only the licensed source.
    $discovery = new PluginDiscovery(sys_get_temp_dir().'/magna-no-such-base-'.uniqid());

    return array_map(fn ($i) => $i->manifest->name, $discovery->discover());
}

it('discovers a licence-installed plugin that has no composer wiring', function (): void {
    licensedRecord($this->dir);

    expect(discoveredNames())->toContain('acme/licensed-widget');
});

it('lists a licence-installed plugin', function (): void {
    licensedRecord($this->dir);
    app()->instance(PluginDiscovery::class, new PluginDiscovery(sys_get_temp_dir().'/magna-no-such-base'));

    $this->artisan('magna:plugin:list')->expectsOutputToContain('acme/licensed-widget')->assertSuccessful();
});

it('gives doctor no not-discovered warning for a licence-installed plugin', function (): void {
    licensedRecord($this->dir);
    app()->instance(PluginDiscovery::class, new PluginDiscovery(sys_get_temp_dir().'/magna-no-such-base'));

    $this->artisan('magna:plugin:doctor')->doesntExpectOutputToContain('no longer discovered');
});

it('still warns when the licensed plugin manifest is gone from disk', function (): void {
    licensedRecord($this->dir);
    unlink($this->dir.'/magna.json');
    app()->instance(PluginDiscovery::class, new PluginDiscovery(sys_get_temp_dir().'/magna-no-such-base'));

    expect(discoveredNames())->not->toContain('acme/licensed-widget');
});

it('does not trust an unlicensed record or an unrecorded directory under the root', function (): void {
    expect(discoveredNames())->not->toContain('acme/licensed-widget');

    licensedRecord($this->dir, licensed: false);

    expect(discoveredNames())->not->toContain('acme/licensed-widget');
});

it('ignores a licensed record whose path escapes the plugins root', function (): void {
    $outside = storage_path('framework/testing/elsewhere-'.uniqid());
    mkdir($outside, 0777, true);
    file_put_contents($outside.'/magna.json', json_encode(licensedManifest()));
    licensedRecord($outside);

    try {
        expect(discoveredNames())->not->toContain('acme/licensed-widget');
    } finally {
        (new Filesystem)->remove($outside);
    }
});
