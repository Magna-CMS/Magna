<?php

declare(strict_types=1);

namespace Magna\Support;

/**
 * The directory a Composer `"type": "path"` repository URL names.
 *
 * Both URL shapes occur in this repository's own files. A working copy wires
 * its plugins relatively ("plugins-dev/magna/forms", "../magna-plugin-sdk"),
 * and bin/build-release.php resolves the same repositories to absolute
 * build-machine directories for a hub archive ("/srv/src/..." on POSIX,
 * "C:/Users/..." on Windows). Composer accepts either, so every reader of the
 * `repositories` array has to.
 *
 * Three readers ask this question: PluginDiscovery, deciding which plugins-dev
 * directory Composer considers wired in; ComposerManifestRepair, deciding
 * whether a repository still points at anything; and path_repo_dir() in
 * bin/support/release-composer.php, reading a source's own manifests during a
 * build. PluginDiscovery used to join unconditionally, so an absolute URL
 * produced "C:/app/C:/app/plugins-dev/magna/forms", matched the normalized
 * directory of no discovered manifest, and the plugin silently disappeared —
 * surfacing as "Plugin [magna/forms] was not found. Run `composer require
 * magna/forms` first." while it sat wired, installed and present on disk.
 * Keeping the rule in one place is what stops the next reader implementing
 * half of it.
 *
 * No realpath() here: a repository URL may legitimately name a directory that
 * does not exist — which is exactly what ComposerManifestRepair looks for — so
 * callers that need a comparable identity resolve it themselves.
 */
final class ComposerPathRepository
{
    /**
     * Whether a repository URL stands on its own rather than being relative to
     * the directory holding composer.json.
     *
     * A Windows drive path counts as absolute on Linux too. It is not absolute
     * there, but joining it onto the base path would still name nothing, and
     * saying "this URL points nowhere" is more honest than reporting a
     * concatenation nobody wrote.
     */
    public static function isAbsolute(string $url): bool
    {
        return str_starts_with($url, '/')
            || str_starts_with($url, '\\')
            || preg_match('#^[A-Za-z]:[/\\\\]#', $url) === 1;
    }

    /**
     * Forward slashes, no trailing one. `$basePath` is the directory holding
     * the composer.json the URL was read from, and is ignored for an absolute
     * URL.
     */
    public static function resolve(string $basePath, string $url): string
    {
        $path = self::isAbsolute($url)
            ? $url
            : rtrim(str_replace('\\', '/', $basePath), '/').'/'.$url;

        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
