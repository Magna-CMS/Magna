<?php

declare(strict_types=1);

namespace Magna\Marketplace;

use Closure;
use Composer\InstalledVersions;

/**
 * Whether a plugin on this site comes from a local folder rather than from a
 * published release — the one case the panel's "Update now" can never win.
 *
 * A plugin installed that way has a `path` repository in the site's
 * composer.json and sits at `dev-main`. Composer treats that repository as
 * canonical: every other repository's copy of the package is ignored, so the
 * pinned `composer require vendor/plugin:vX.Y.Z` an update runs cannot find
 * the release and dies with "has higher repository priority … that repository
 * is canonical". Composer reverts cleanly, so nothing is damaged, but what the
 * admin was shown was that raw resolver output. This answers the question
 * BEFORE Composer is asked, so the panel can say plainly what is going on and
 * run nothing.
 *
 * Two independent signs, either of which blocks:
 *   - a canonical path repository whose directory holds this package, and
 *   - the installed package sitting at a `dev-*` version.
 */
final class PathInstallDetector
{
    /** @var Closure(string): ?string */
    private readonly Closure $installedVersion;

    /**
     * @param  string|null  $basePath  The site root holding composer.json; the application's own by default.
     * @param  (Closure(string): ?string)|null  $installedVersion  The installed version of a package, or null when it
     *                                                             is not installed; Composer's own record by default.
     */
    public function __construct(
        private readonly ?string $basePath = null,
        ?Closure $installedVersion = null,
    ) {
        $this->installedVersion = $installedVersion ?? static function (string $package): ?string {
            return InstalledVersions::isInstalled($package)
                ? InstalledVersions::getPrettyVersion($package)
                : null;
        };
    }

    public function isPathInstalled(string $package): bool
    {
        return $this->hasCanonicalPathRepository($package) || $this->isInstalledAsDevVersion($package);
    }

    public static function noticeTitle(): string
    {
        return "This plugin can't be updated from the panel";
    }

    public static function noticeBody(string $displayName): string
    {
        return "{$displayName} is installed from a local development folder on this server, so panel updates are turned off for it."
            .' Update the development folder itself, or reinstall the plugin from the marketplace to enable one-click updates.';
    }

    private function isInstalledAsDevVersion(string $package): bool
    {
        $version = ($this->installedVersion)($package);

        return $version !== null && str_starts_with(strtolower($version), 'dev-');
    }

    private function hasCanonicalPathRepository(string $package): bool
    {
        foreach ($this->repositories() as $repository) {
            if (($repository['type'] ?? null) !== 'path') {
                continue;
            }

            // Composer's default: a repository is canonical unless it says
            // otherwise. Only a canonical one hides the package's releases.
            if (($repository['canonical'] ?? true) === false) {
                continue;
            }

            $url = $repository['url'] ?? null;
            if (! is_string($url) || $url === '') {
                continue;
            }

            if (in_array($package, $this->packagesIn($url), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The repository entries of the site's composer.json. Composer accepts a
     * list or an object keyed by repository name, and entries such as
     * `{"packagist.org": false}` that are not repositories at all.
     *
     * @return list<array<mixed>>
     */
    private function repositories(): array
    {
        $path = rtrim($this->basePath ?? base_path(), '/\\').DIRECTORY_SEPARATOR.'composer.json';

        $raw = is_file($path) ? @file_get_contents($path) : false;
        if ($raw === false) {
            return [];
        }

        /** @var mixed $manifest */
        $manifest = json_decode($raw, true);
        $repositories = is_array($manifest) ? ($manifest['repositories'] ?? null) : null;

        return is_array($repositories)
            ? array_values(array_filter($repositories, 'is_array'))
            : [];
    }

    /**
     * The package names a path repository supplies, read from each matching
     * directory's own composer.json (a wildcard url such as
     * `plugins-dev/magna/*` is expanded, as Composer does).
     *
     * @return list<string>
     */
    private function packagesIn(string $url): array
    {
        $names = [];

        foreach ((array) glob($this->absolute($url).'/composer.json') as $manifest) {
            if (! is_string($manifest)) {
                continue;
            }

            /** @var mixed $decoded */
            $decoded = json_decode((string) @file_get_contents($manifest), true);

            if (is_array($decoded) && is_string($decoded['name'] ?? null)) {
                $names[] = $decoded['name'];
            }
        }

        return $names;
    }

    private function absolute(string $url): string
    {
        $isAbsolute = str_starts_with($url, '/')
            || str_starts_with($url, DIRECTORY_SEPARATOR)
            || preg_match('#^[A-Za-z]:[/\\\\]#', $url) === 1;

        return $isAbsolute ? $url : rtrim($this->basePath ?? base_path(), '/\\').DIRECTORY_SEPARATOR.$url;
    }
}
