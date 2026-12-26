<?php

declare(strict_types=1);

use Magna\Marketplace\PathInstallDetector;

/**
 * The failure this exists for: Update now on a plugin installed from a local
 * folder (a canonical `path` repository, package at dev-main) always dies in
 * Composer with "has higher repository priority … that repository is
 * canonical", and the admin was shown that raw resolver output.
 */
beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/magna-pathinstall-'.bin2hex(random_bytes(6));
    mkdir($this->root.'/plugins-dev/magna/blog', 0777, true);
    file_put_contents($this->root.'/plugins-dev/magna/blog/composer.json', (string) json_encode(['name' => 'magna-cms/blog']));

    $this->site = function (array $manifest): void {
        file_put_contents($this->root.'/composer.json', (string) json_encode($manifest));
    };

    // Not installed anywhere unless a test says otherwise.
    $this->notInstalled = fn (string $package): ?string => null;
});

afterEach(function (): void {
    $remove = function (string $path) use (&$remove): void {
        foreach ((array) glob($path.'/{,.}*', GLOB_BRACE) as $child) {
            if (! is_string($child) || in_array(basename($child), ['.', '..'], true)) {
                continue;
            }

            is_dir($child) ? $remove($child) : unlink($child);
        }

        rmdir($path);
    };

    $remove($this->root);
});

it('flags a plugin served by a canonical path repository', function (): void {
    ($this->site)(['repositories' => [['type' => 'path', 'url' => 'plugins-dev/magna/blog']]]);

    expect((new PathInstallDetector($this->root, $this->notInstalled))->isPathInstalled('magna-cms/blog'))->toBeTrue();
});

it('sees through a wildcard path repository and a repositories object keyed by name', function (): void {
    ($this->site)(['repositories' => [
        'packagist.org' => false,
        'dev' => ['type' => 'path', 'url' => 'plugins-dev/magna/*'],
    ]]);

    expect((new PathInstallDetector($this->root, $this->notInstalled))->isPathInstalled('magna-cms/blog'))->toBeTrue();
});

it('lets a normal install proceed', function (): void {
    ($this->site)(['repositories' => [['type' => 'composer', 'url' => 'https://repo.packagist.org']], 'require' => ['magna-cms/blog' => '^1.7']]);

    expect((new PathInstallDetector($this->root, fn (string $p): string => 'v1.7.3'))->isPathInstalled('magna-cms/blog'))->toBeFalse();
});

it('does not flag a plugin that a path repository merely sits beside', function (): void {
    // The repository supplies magna-cms/blog; it says nothing about forms.
    ($this->site)(['repositories' => [['type' => 'path', 'url' => 'plugins-dev/magna/blog']]]);

    expect((new PathInstallDetector($this->root, $this->notInstalled))->isPathInstalled('magna-cms/forms'))->toBeFalse();
});

it('ignores a path repository that is not canonical', function (): void {
    // A non-canonical repository does not hide Packagist's releases, so the
    // pinned require can still resolve — nothing to block.
    ($this->site)(['repositories' => [['type' => 'path', 'url' => 'plugins-dev/magna/blog', 'canonical' => false]]]);

    expect((new PathInstallDetector($this->root, $this->notInstalled))->isPathInstalled('magna-cms/blog'))->toBeFalse();
});

it('flags a plugin installed at a dev version even with no path repository in composer.json', function (): void {
    ($this->site)(['require' => ['magna-cms/blog' => '^1.7']]);

    expect((new PathInstallDetector($this->root, fn (string $p): string => 'dev-main'))->isPathInstalled('magna-cms/blog'))->toBeTrue();
});

it('copes with a site that has no readable composer.json', function (): void {
    expect((new PathInstallDetector($this->root, $this->notInstalled))->isPathInstalled('magna-cms/blog'))->toBeFalse();
});

it('words the notice in plain product language', function (): void {
    expect(PathInstallDetector::noticeTitle())->toBe("This plugin can't be updated from the panel")
        ->and(PathInstallDetector::noticeBody('Magna Blog'))->toBe(
            'Magna Blog is installed from a local development folder on this server, so panel updates are turned off for it.'
            .' Update the development folder itself, or reinstall the plugin from the marketplace to enable one-click updates.'
        );
});
