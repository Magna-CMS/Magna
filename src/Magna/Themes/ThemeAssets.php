<?php

declare(strict_types=1);

namespace Magna\Themes;

/**
 * Resolves a file inside an installed theme for public serving, and builds
 * the cache-busting URLs that point at it.
 *
 * The fence is layered: the vendor/name pair must be a valid, installed theme,
 * every path segment must be a plain name, the extension must be on the
 * whitelist, and the realpath of the file must sit strictly inside the theme
 * directory (separator included, so `/themes/a/b` never sanctions
 * `/themes/a/b-evil`).
 */
class ThemeAssets
{
    /** @var array<string, string> extension => Content-Type */
    public const TYPES = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
    ];

    public function __construct(private readonly ThemeManager $themes) {}

    /**
     * Absolute path of a servable asset, or null when there is no such file
     * or it must not be served.
     */
    public function resolve(string $vendor, string $theme, string $path): ?string
    {
        $name = $vendor.'/'.$theme;

        if (! ThemeManifest::isValidName($name) || $this->themes->find($name) === null) {
            return null;
        }

        if (! $this->isPlainPath($path) || $this->contentType($path) === null) {
            return null;
        }

        $base = realpath($this->themes->pathFor($name));
        $resolved = $base !== false ? realpath($base.DIRECTORY_SEPARATOR.$path) : false;

        if ($base === false || $resolved === false || ! is_file($resolved)
            || ! str_starts_with($resolved, $base.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $resolved;
    }

    public function contentType(string $path): ?string
    {
        return self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
    }

    /** Versioned URL of a file in the ACTIVE theme; the bare path when none is active. */
    public function urlForActive(string $path): string
    {
        $theme = $this->themes->active();
        $path = ltrim($path, '/');

        if ($theme === null) {
            return '/'.$path;
        }

        [$vendor, $package] = explode('/', $theme->name, 2);
        $file = $this->resolve($vendor, $package, $path);
        $url = route('magna.theme-assets', ['vendor' => $vendor, 'theme' => $package, 'path' => $path], false);

        // Content hash: an edited file gets a new URL, so the immutable
        // one-year cache can never serve a stale copy.
        return $file !== null ? $url.'?v='.substr((string) md5_file($file), 0, 12) : $url;
    }

    private function isPlainPath(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }
}
