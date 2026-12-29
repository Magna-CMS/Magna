<?php

declare(strict_types=1);

namespace Magna\Plugins;

use Composer\Autoload\ClassLoader;
use JsonException;
use Magna\Support\ComposerLoader;

/**
 * Registers an installed plugin's PSR-4 namespaces on the running Composer
 * autoloader.
 *
 * Composer normally does this: a plugin installed through `composer require`
 * (Marketplace) or a `type: path` repository is in vendor/composer/autoload_*.
 * A plugin installed by dropping files on disk — the Core Plugin Manager's zip
 * upload — is not, and on a host with no Composer binary there is nothing to
 * regenerate those maps. Its entry class then fails to autoload on the *next*
 * request, and bootEnabledPlugins() auto-disables the plugin as "files
 * missing".
 *
 * Registering here makes file-dropped plugins work with or without Composer.
 * It does not replace Composer: a plugin with third-party dependencies of its
 * own still needs `composer require` to fetch them.
 *
 * The classmap-authoritative problem, and why this class does not rely on
 * Composer alone: an authoritative classmap makes Composer's loader answer
 * "no" for any class not already in its map, WITHOUT consulting the PSR-4
 * rules registered here — so addPsr4() silently achieves nothing and a
 * freshly installed plugin's entry class is unfindable. Release archives no
 * longer ship that flag, but CoreUpdater deliberately never replaces
 * vendor/ (a customer's vendor/ holds packages a core release knows nothing
 * about), so every site that UPDATED from an older archive keeps the
 * authoritative loader forever. That is not a state a plugin install can
 * repair on a host with no Composer binary.
 *
 * So the prefixes are also registered on an autoloader of our own, appended
 * after Composer's. It only ever answers for prefixes belonging to installed
 * plugins, and only when Composer has already declined — no cost to any
 * other class lookup, and correct whatever mode Composer is in.
 */
final class PluginAutoloader
{
    /**
     * All of this state is static because spl_autoload_register() is: a
     * registered callback outlives the container instance that created it.
     * Anything one PluginAutoloader instance has taught the process-wide
     * autoloader stack is therefore a fact about the PROCESS, and the guards
     * that keep register() idempotent must live at the same scope. With them
     * on the instance instead, every fresh app (each test in a suite run,
     * every worker boot under Octane) appended one more fallback closure and
     * one more duplicate directory to Composer's PSR-4 rules — thousands of
     * dead callbacks each walking the filesystem on every class-lookup miss.
     */

    /** @var array<string, true> Prefix+path pairs already registered this process. */
    private static array $registered = [];

    /** @var array<string, list<string>> PSR-4 prefix => absolute directories, for our own loader. */
    private static array $prefixes = [];

    private static bool $fallbackRegistered = false;

    private static ?ClassLoader $loader = null;

    private static bool $resolved = false;

    /**
     * Idempotent: safe to call for every enabled plugin on every boot.
     */
    public function register(string $pluginBasePath): void
    {
        $composerJson = rtrim($pluginBasePath, '/\\').'/composer.json';
        if (! is_file($composerJson)) {
            return;
        }

        $raw = file_get_contents($composerJson);
        if ($raw === false) {
            return;
        }

        try {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        $autoload = $decoded['autoload'] ?? null;
        if (! is_array($autoload) || ! is_array($autoload['psr-4'] ?? null)) {
            return;
        }

        /** @var array<string, string|list<string>> $psr4 */
        $psr4 = $autoload['psr-4'];

        $loader = $this->loader();

        $root = realpath($pluginBasePath);
        if ($root === false) {
            return;
        }
        $root = str_replace('\\', '/', $root);

        foreach ($psr4 as $prefix => $paths) {
            foreach ((array) $paths as $path) {
                $absolute = realpath(rtrim($pluginBasePath, '/\\').'/'.ltrim((string) $path, '/'));
                if ($absolute === false || ! is_dir($absolute)) {
                    continue;
                }
                $absolute = str_replace('\\', '/', $absolute);

                // The autoload map lives in the plugin's own composer.json,
                // which arrives inside an uploaded zip. A path of "../../.."
                // would map a namespace onto application source and let a
                // plugin's classname resolve to core files it does not own.
                if ($absolute !== $root && ! str_starts_with($absolute, $root.'/')) {
                    continue;
                }

                $key = $prefix.'|'.$absolute;
                if (isset(self::$registered[$key])) {
                    continue;
                }

                // Composer's own map first — free and correct when it is not
                // in authoritative mode.
                $loader?->addPsr4($prefix, $absolute);

                // And repoint anything Composer's classmap still claims to
                // know about this plugin but can no longer find — see
                // repairClassMap().
                $this->repairClassMap($loader, $prefix, $absolute);

                // And ours, which answers whatever mode Composer is in.
                self::$prefixes[$prefix][] = $absolute;
                $this->registerFallback();

                self::$registered[$key] = true;
            }
        }
    }

    /**
     * Append our own PSR-4 resolver, once. Appended rather than prepended so
     * Composer answers first for everything it knows; this only ever runs for
     * classes nothing else could load, and returns immediately unless the
     * name starts with a prefix an installed plugin registered.
     */
    private function registerFallback(): void
    {
        if (self::$fallbackRegistered) {
            return;
        }

        self::$fallbackRegistered = true;

        spl_autoload_register(static function (string $class): void {
            foreach (self::$prefixes as $prefix => $directories) {
                if (! str_starts_with($class, $prefix)) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

                $live = [];

                foreach ($directories as $directory) {
                    $file = $directory.'/'.$relative;

                    if (is_file($file)) {
                        require $file;

                        return;
                    }

                    // A plugin directory that has gone (uninstall, a test's
                    // temp dir) — stop stat()ing inside it on every future
                    // miss. Its $registered key goes too, so a reinstall at
                    // the same path registers cleanly.
                    if (is_dir($directory)) {
                        $live[] = $directory;
                    } else {
                        unset(self::$registered[$prefix.'|'.$directory]);
                    }
                }

                if ($live === []) {
                    unset(self::$prefixes[$prefix]);
                } elseif (count($live) !== count($directories)) {
                    self::$prefixes[$prefix] = $live;
                }
            }
        });
    }

    /**
     * Repoint classmap entries for this plugin that name a file that is gone.
     *
     * The appended fallback above answers when Composer says "no". It cannot
     * help when Composer says "yes" and is wrong, because ClassLoader::findFile
     * consults its classmap BEFORE any PSR-4 rule and returns that path without
     * checking it exists — so the include fatals and no later autoloader is
     * ever asked.
     *
     * That is not hypothetical. A plugin installed through Composer as a path
     * repository is mapped into vendor/{vendor}/{package}; if that directory
     * later goes (a failed install rolling its files back, a deploy that did
     * not carry a symlink, a vendor/ restored from a machine that had it), the
     * classmap keeps pointing there. On a host with no Composer binary nothing
     * can regenerate it, and every attempt to enable the plugin dies on
     *
     *   include(.../vendor/magna/restaurant-finance/src/…Plugin.php):
     *   Failed to open stream: No such file or directory
     *
     * for files that are sitting in plugins-dev/ the whole time. addClassMap()
     * merges with the later value winning, so pointing the dead entries at the
     * real files repairs the loader for this request — and, because this runs
     * on every boot for every enabled plugin, for every request after it.
     *
     * Only entries under this plugin's own prefix are touched, and only ones
     * whose file is missing and whose class is found in the directory the
     * plugin actually declares.
     */
    private function repairClassMap(?ClassLoader $loader, string $prefix, string $directory): void
    {
        if ($loader === null) {
            return;
        }

        $repairs = [];

        foreach ($loader->getClassMap() as $class => $file) {
            if (! str_starts_with($class, $prefix) || is_file($file)) {
                continue;
            }

            $candidate = $directory.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

            if (is_file($candidate)) {
                $repairs[$class] = $candidate;
            }
        }

        if ($repairs !== []) {
            $loader->addClassMap($repairs);
        }
    }

    private function loader(): ?ClassLoader
    {
        if (self::$resolved) {
            return self::$loader;
        }

        self::$resolved = true;

        return self::$loader = ComposerLoader::instance();
    }
}
