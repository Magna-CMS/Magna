<?php

declare(strict_types=1);

/*
 * `php artisan optimize` failed on a 1.7.4 release install at its views step:
 * `The "…/resources/views" directory does not exist.` Laravel's default view
 * path is resources/views, which neither the repository nor a release
 * archive carries, and view:cache walks every path with Symfony Finder.
 * Neither this checkout nor CI has the directory either, so the artisan
 * test below reproduces the release layout as it stands.
 */

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Artisan;
use Magna\Support\ViewPaths;
use Tests\TestCase;

uses(TestCase::class);

it('drops view paths that do not exist and keeps the ones that do', function (): void {
    $config = new Repository(['view' => ['paths' => [
        base_path('resources/views-that-do-not-exist'),
        base_path('src/Magna/Admin/Resources/views'),
    ]]]);

    ViewPaths::dropMissing($config);

    expect($config->get('view.paths'))->toBe([base_path('src/Magna/Admin/Resources/views')]);
});

it('boots with no view path that is missing on disk', function (): void {
    $missing = array_filter((array) config('view.paths'), fn (mixed $path): bool => ! is_dir((string) $path));

    expect($missing)->toBe([]);
});

it('caches views on a tree without resources/views', function (): void {
    try {
        expect(Artisan::call('view:cache'))->toBe(0);
    } finally {
        Artisan::call('view:clear');
    }
})->skip(fn (): bool => is_dir(resource_path('views')), 'resources/views exists here; the release layout cannot be reproduced');
