<?php

declare(strict_types=1);

namespace Magna\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * Keeps directories that do not exist out of `view.paths`.
 *
 * Laravel's default is `[resource_path('views')]`. Core keeps none of its
 * views there (they live under src/Magna, namespaced), and a release archive
 * carries no resources/views. Rendering never noticed, because the finder
 * only looks up a name it is asked for. `php artisan view:cache` walks every
 * path with Symfony Finder, though, and Finder throws on a missing directory:
 * `The "…/resources/views" directory does not exist.` `optimize` runs
 * view:cache after config and routes, so on a 1.7.4 install the deploy
 * command everyone runs failed halfway, and its views step had never worked.
 *
 * Shipping an empty resources/views would fix fresh installs only. An update
 * never overlays resources/ (see CoreOwnedPaths), so sites updated from an
 * older release would stay broken. This lives under src/Magna, which every
 * update does deliver. A directory a site creates later is picked up on the
 * next boot, because the check runs on every boot.
 *
 * Runs in register(). Laravel binds `view.finder` lazily, and it reads
 * `view.paths` only when something first resolves the view factory.
 */
final class ViewPaths
{
    public static function dropMissing(Repository $config): void
    {
        $paths = $config->get('view.paths');

        if (! is_array($paths)) {
            return;
        }

        $config->set('view.paths', array_values(array_filter(
            $paths,
            static fn (mixed $path): bool => is_string($path) && is_dir($path),
        )));
    }
}
