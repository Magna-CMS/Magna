<?php

declare(strict_types=1);

/**
 * Filament's published panel assets must be the ones the release bundles.
 *
 * public/js/filament, public/css/filament and public/fonts/filament are
 * tracked in git, copies `filament:assets` made from whatever Filament the
 * committing checkout had. The release then installs its own vendor/ in the
 * staging tree, and nothing tied the two together. v1.7.4 shipped Filament
 * v5.11.4 in vendor/ beside JavaScript from an older Filament: the panel
 * markup called `navigationCompleted`, which the stale app.js never defined,
 * so Alpine and Livewire never booted on a fresh install. Sidebar groups were
 * dead and every wire:click did nothing, System Info's own "publish assets"
 * button included, which left a site no way to recover without a terminal.
 *
 * build-release.php therefore runs `filament:assets` inside the staged tree,
 * against the staged vendor/, and then refuses to zip if any asset below
 * still differs from the vendor file it is published from.
 */

/**
 * Every panel asset Filament publishes from a file in its own dist/, keyed by
 * where `filament:assets` writes it. Paths are relative to $root.
 *
 * The scripts and theme are listed by hand because Filament names them by
 * registration id, not by file. Alpine components and fonts are discovered,
 * so a component a newer Filament adds is checked without editing this list.
 *
 * @return array<string, string> public path => vendor path
 */
function release_filament_asset_pairs(string $root): array
{
    $pairs = [
        'public/css/filament/filament/app.css' => 'vendor/filament/filament/dist/theme.css',
        'public/js/filament/actions/actions.js' => 'vendor/filament/actions/dist/index.js',
        'public/js/filament/filament/app.js' => 'vendor/filament/filament/dist/index.js',
        'public/js/filament/filament/echo.js' => 'vendor/filament/filament/dist/echo.js',
        'public/js/filament/notifications/notifications.js' => 'vendor/filament/notifications/dist/index.js',
        'public/js/filament/schemas/schemas.js' => 'vendor/filament/schemas/dist/index.js',
        'public/js/filament/support/support.js' => 'vendor/filament/support/dist/index.js',
        'public/js/filament/tables/tables.js' => 'vendor/filament/tables/dist/index.js',
    ];

    foreach (glob($root.'/vendor/filament/*/dist/components', GLOB_ONLYDIR) ?: [] as $directory) {
        $package = basename(dirname($directory, 2));

        foreach (release_filament_files_under($directory) as $relative) {
            if (str_ends_with($relative, '.js')) {
                $pairs["public/js/filament/{$package}/components/{$relative}"] = "vendor/filament/{$package}/dist/components/{$relative}";
            }
        }
    }

    // `filament:assets` flattens a font directory into public/fonts and skips
    // its scripts, exactly as mirrored here.
    foreach (glob($root.'/vendor/filament/*/dist/fonts/*', GLOB_ONLYDIR) ?: [] as $directory) {
        $package = basename(dirname($directory, 3));
        $font = basename($directory);

        foreach (release_filament_files_under($directory) as $relative) {
            if (! str_ends_with($relative, '.js')) {
                $pairs["public/fonts/filament/{$package}/{$font}/".basename($relative)] = "vendor/filament/{$package}/dist/fonts/{$font}/{$relative}";
            }
        }
    }

    ksort($pairs);

    return $pairs;
}

/**
 * Why the panel assets under $root cannot ship: one line per asset that is
 * missing or differs from the vendor file it is published from. Empty when
 * every one matches.
 *
 * An asset whose vendor source does not exist is skipped, because a Filament
 * release may drop a package's script. The panel's own app.js is the one
 * exception: without its source nothing can be checked, so its absence is a
 * failure rather than a silent pass.
 *
 * @return list<string>
 */
function release_filament_asset_drift(string $root): array
{
    if (! is_file($root.'/vendor/filament/filament/dist/index.js')) {
        return ['vendor/filament/filament/dist/index.js is missing, so the panel assets cannot be checked against the bundled Filament.'];
    }

    $problems = [];

    foreach (release_filament_asset_pairs($root) as $public => $vendor) {
        if (! is_file($root.'/'.$vendor)) {
            continue;
        }

        if (! is_file($root.'/'.$public)) {
            $problems[] = "{$public} is missing; it should be a copy of {$vendor}.";

            continue;
        }

        if (hash_file('sha256', $root.'/'.$public) !== hash_file('sha256', $root.'/'.$vendor)) {
            $problems[] = "{$public} differs from {$vendor}.";
        }
    }

    return $problems;
}

/**
 * Files below $directory, relative to it, with forward slashes.
 *
 * @return list<string>
 */
function release_filament_files_under(string $directory): array
{
    $files = [];
    $tree = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($tree as $file) {
        /** @var SplFileInfo $file */
        if ($file->isFile()) {
            $files[] = strtr(substr($file->getPathname(), strlen($directory) + 1), ['\\' => '/']);
        }
    }

    sort($files);

    return $files;
}
