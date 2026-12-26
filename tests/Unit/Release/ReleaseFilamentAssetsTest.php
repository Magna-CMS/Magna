<?php

declare(strict_types=1);

/*
 * v1.7.4 bundled Filament v5.11.4 in vendor/ and shipped the panel scripts
 * tracked in public/js/filament from an older Filament. On a fresh install
 * the panel threw `navigationCompleted is not defined`, Alpine and Livewire
 * never booted, and no button in the panel could repair it. A release now
 * publishes the assets from its own vendor/ and refuses to zip on any drift.
 */

require_once dirname(__DIR__, 3).'/bin/support/release-filament.php';

/**
 * A release-shaped tree with a minimal Filament dist/ and, unless told
 * otherwise, public copies identical to it.
 *
 * @param  array<string, string>  $overrides  relative path => contents
 * @param  list<string>  $omit  relative paths to leave out
 */
function filamentReleaseTree(array $overrides = [], array $omit = []): string
{
    $root = sys_get_temp_dir().'/magna-filament-assets-'.bin2hex(random_bytes(6));

    $files = [
        'vendor/filament/filament/dist/index.js' => 'app v5.11.4',
        'vendor/filament/filament/dist/echo.js' => 'echo v5.11.4',
        'vendor/filament/filament/dist/theme.css' => 'theme v5.11.4',
        'vendor/filament/filament/dist/fonts/inter/index.css' => 'inter css',
        'vendor/filament/filament/dist/fonts/inter/inter-latin.woff2' => 'inter font',
        'vendor/filament/support/dist/index.js' => 'support v5.11.4',
        'vendor/filament/forms/dist/components/select.js' => 'select v5.11.4',
        'vendor/filament/forms/dist/components/text-input/password-reveal.js' => 'reveal v5.11.4',
        'public/js/filament/filament/app.js' => 'app v5.11.4',
        'public/js/filament/filament/echo.js' => 'echo v5.11.4',
        'public/css/filament/filament/app.css' => 'theme v5.11.4',
        'public/fonts/filament/filament/inter/index.css' => 'inter css',
        'public/fonts/filament/filament/inter/inter-latin.woff2' => 'inter font',
        'public/js/filament/support/support.js' => 'support v5.11.4',
        'public/js/filament/forms/components/select.js' => 'select v5.11.4',
        'public/js/filament/forms/components/text-input/password-reveal.js' => 'reveal v5.11.4',
    ];

    foreach (array_merge($files, $overrides) as $path => $contents) {
        if (in_array($path, $omit, true)) {
            continue;
        }

        @mkdir(dirname($root.'/'.$path), 0755, true);
        file_put_contents($root.'/'.$path, $contents);
    }

    return $root;
}

function removeFilamentReleaseTree(string $root): void
{
    $tree = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($tree as $entry) {
        /** @var SplFileInfo $entry */
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }

    rmdir($root);
}

it('passes a tree whose panel assets are the bundled Filament', function (): void {
    $root = filamentReleaseTree();

    try {
        expect(release_filament_asset_drift($root))->toBe([]);
    } finally {
        removeFilamentReleaseTree($root);
    }
});

it('refuses the v1.7.4 shape: an app.js older than vendor/filament', function (): void {
    $root = filamentReleaseTree(['public/js/filament/filament/app.js' => 'app v5.8.4']);

    try {
        expect(release_filament_asset_drift($root))
            ->toBe(['public/js/filament/filament/app.js differs from vendor/filament/filament/dist/index.js.']);
    } finally {
        removeFilamentReleaseTree($root);
    }
});

it('refuses a component the bundled Filament ships but public/ lacks', function (): void {
    $root = filamentReleaseTree(omit: ['public/js/filament/forms/components/text-input/password-reveal.js']);

    try {
        expect(release_filament_asset_drift($root))->toBe([
            'public/js/filament/forms/components/text-input/password-reveal.js is missing; it should be a copy of vendor/filament/forms/dist/components/text-input/password-reveal.js.',
        ]);
    } finally {
        removeFilamentReleaseTree($root);
    }
});

it('checks the theme and fonts as well as the scripts', function (): void {
    $root = filamentReleaseTree([
        'public/css/filament/filament/app.css' => 'theme v5.8.4',
        'public/fonts/filament/filament/inter/index.css' => 'old inter css',
    ]);

    try {
        expect(release_filament_asset_drift($root))->toBe([
            'public/css/filament/filament/app.css differs from vendor/filament/filament/dist/theme.css.',
            'public/fonts/filament/filament/inter/index.css differs from vendor/filament/filament/dist/fonts/inter/index.css.',
        ]);
    } finally {
        removeFilamentReleaseTree($root);
    }
});

it('fails rather than passes when the panel script has no vendor source to compare', function (): void {
    $root = filamentReleaseTree(omit: ['vendor/filament/filament/dist/index.js']);

    try {
        expect(release_filament_asset_drift($root))->toHaveCount(1)
            ->and(release_filament_asset_drift($root)[0])->toContain('vendor/filament/filament/dist/index.js is missing');
    } finally {
        removeFilamentReleaseTree($root);
    }
});

it('maps every published asset to the dist file filament:assets copies it from', function (): void {
    $root = filamentReleaseTree();

    try {
        expect(release_filament_asset_pairs($root))
            ->toMatchArray([
                'public/js/filament/filament/app.js' => 'vendor/filament/filament/dist/index.js',
                'public/css/filament/filament/app.css' => 'vendor/filament/filament/dist/theme.css',
                'public/js/filament/forms/components/select.js' => 'vendor/filament/forms/dist/components/select.js',
                'public/js/filament/forms/components/text-input/password-reveal.js' => 'vendor/filament/forms/dist/components/text-input/password-reveal.js',
                'public/fonts/filament/filament/inter/inter-latin.woff2' => 'vendor/filament/filament/dist/fonts/inter/inter-latin.woff2',
            ]);
    } finally {
        removeFilamentReleaseTree($root);
    }
});

it('publishes from the staged vendor and checks for drift before the archive is written', function (): void {
    $script = (string) file_get_contents(dirname(__DIR__, 3).'/bin/build-release.php');

    $install = strpos($script, 'install --no-dev');
    $publish = strpos($script, "escapeshellarg(\$stage.'/artisan')");
    $guard = strpos($script, 'release_filament_asset_drift($stage)');
    $zip = strpos($script, 'new ZipArchive;');

    expect($script)->toContain("'%s %s filament:assets --no-interaction 2>&1'")
        ->and($install)->not->toBeFalse()
        ->and($publish)->not->toBeFalse('The staged release no longer publishes Filament assets.')
        ->and($guard)->not->toBeFalse('The staged release is no longer checked for asset drift.')
        ->and($install)->toBeLessThan((int) $publish)
        ->and($publish)->toBeLessThan((int) $guard)
        ->and($guard)->toBeLessThan((int) $zip);
});
