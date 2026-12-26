<?php

declare(strict_types=1);

namespace Magna\Errors;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\ServiceProvider;

/**
 * Magna's own error pages, in place of the framework's stock ones.
 *
 * Laravel finds an HTTP error page as `errors::{status}`, and it rebuilds
 * that namespace on every render (RegisterErrorViewPaths calls
 * View::replaceNamespace with `{path}/errors` for each entry of
 * `view.paths`, then its own views). A `loadViewsFrom(..., 'errors')` here
 * would therefore be wiped the first time a page is rendered: `view.paths`
 * is the one input that survives. Laravel's documented override location,
 * `resources/views/errors`, is not an option either, because a release
 * archive carries no resources/views (see Magna\Support\ViewPaths).
 *
 * So this directory is appended to `view.paths`. Appended, not prepended:
 * a site that does create resources/views/errors keeps the last word, and
 * the framework's views stay behind ours as the fallback.
 *
 * The same directory is also the `magna-errors` namespace, for the shared
 * page shell and the database-unavailable page, which is rendered directly
 * rather than through the HTTP exception path. Both are registered in
 * register(), not boot(): when a database is down, another provider's boot
 * can be what throws, and the page that explains it must already exist.
 */
final class ErrorPagesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $views = __DIR__.'/resources/views';

        self::appendViewPath($this->app->make('config'), $views);

        $this->loadViewsFrom($views.'/errors', 'magna-errors');
    }

    /**
     * Idempotent, because `config:cache` captures the value this produces and
     * the next boot runs it again over the cached list.
     */
    public static function appendViewPath(Repository $config, string $path): void
    {
        $paths = $config->get('view.paths');
        $paths = is_array($paths) ? array_values($paths) : [];

        if (in_array($path, $paths, true)) {
            return;
        }

        $paths[] = $path;
        $config->set('view.paths', $paths);
    }
}
