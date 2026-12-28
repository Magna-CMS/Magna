<?php

declare(strict_types=1);

namespace Magna\Updater;

use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Facade;
use Laravel\Octane\OctaneServiceProvider;
use Magna\Admin\AdminAssetPublisher;
use Magna\Support\Runtime;
use Throwable;

/**
 * Make the process tree notice the files changed underneath it.
 *
 * Caches first. Then the two that were missing for a long time: a queue
 * worker that ran the apply keeps the previous release's classes in memory
 * and would autoload NEW files for anything it had not touched yet — one
 * process, two versions — so every worker is told to exit after its current
 * job. And opcache holds the old compiled files at the same paths; under
 * `validate_timestamps=0` nothing would ever notice the switch. The CLI's
 * opcache is separate from the web server's, so the reset only helps where
 * it runs in a web SAPI.
 */
final class RuntimeRefresh
{
    public function __construct(
        private readonly UpdateRunLog $log,
        private readonly AdminAssetPublisher $assets,
        private readonly Application $app,
    ) {}

    /** Everything, in the order the old apply did it. */
    public function refresh(): void
    {
        $this->clearCaches();
        $this->restartWorkers();
        $this->resetOpcache();
        $this->reloadOctane();
    }

    public function clearCaches(): void
    {
        foreach (['config:clear', 'route:clear', 'view:clear', 'event:clear'] as $command) {
            $this->call($command);
        }

        // Filament caches its discovered panel components under
        // bootstrap/cache; a release that adds or removes a page must not
        // leave the old list answering.
        $this->call('filament:clear-cached-components');

        // A release can bump vendor/filament, and public/js|css/filament are
        // not core-owned paths, so the panel would run new PHP against old
        // JavaScript. Only REQUESTED here: this runs during provider boot,
        // before plugins register their assets — publishing now would copy
        // Filament's and drop every plugin's. The request terminates with
        // all of them booted, and publishes then.
        $this->assets->requestPublish();
    }

    /**
     * Warm again what was warm before the switch, and nothing else, so a site
     * that never cached is not made to. $caches is the journal's map of what
     * was warm: `config` and `routes`, each true or absent.
     *
     * The commands run in-process, inside whatever request or job is finishing
     * the update, and `config:cache` boots a second application to read the
     * fresh configuration and never puts the global one back. After it the
     * container, the facades and so `request()` belong to that console
     * application, and everything later in the same request sees `localhost`
     * and an empty router. Laravel's own `route:cache` restores them; this does
     * the same for both, after every command.
     *
     * @param  array<array-key, mixed>  $caches
     */
    public function rewarm(array $caches): void
    {
        foreach (['config' => 'config:cache', 'routes' => 'route:cache'] as $key => $command) {
            if (($caches[$key] ?? false) !== true) {
                continue;
            }

            // The log reads config(), so it is written after the restore.
            try {
                Artisan::call($command);
                $outcome = "`{$command}` re-warmed.";
            } catch (Throwable $e) {
                $outcome = "`{$command}` could not re-warm: ".$e->getMessage();
            } finally {
                $this->restoreApplication();
            }

            $this->log->line($outcome);
        }
    }

    public function restartWorkers(): void
    {
        $this->call('queue:restart');
    }

    public function resetOpcache(): void
    {
        if (PHP_SAPI !== 'cli' && function_exists('opcache_reset')) {
            @opcache_reset();
            $this->log->line('opcache reset');
        }
    }

    public function reloadOctane(): void
    {
        if (class_exists(OctaneServiceProvider::class) && Runtime::isOctane()) {
            $this->call('octane:reload');
        }
    }

    private function restoreApplication(): void
    {
        Container::setInstance($this->app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
    }

    /** A cache that will not clear is a slower site, not a failed update. */
    private function call(string $command): void
    {
        try {
            Artisan::call($command);
        } catch (Throwable $e) {
            $this->log->line("`{$command}` failed: ".$e->getMessage());
        }
    }
}
