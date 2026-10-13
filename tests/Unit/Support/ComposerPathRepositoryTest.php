<?php

declare(strict_types=1);

use Magna\Support\ComposerPathRepository;

/**
 * One rule for what a `type: path` repository URL points at.
 *
 * It was four near-copies — PluginDiscovery, ComposerManifestRepair,
 * VendorPolicy, and path_repo_dir() in bin/support/release-composer.php — and
 * the one that forgot the absolute case silently dropped every plugin the
 * release builder had wired by absolute path. These cases pin the shape of
 * each URL all four now agree on.
 */
it('leaves an absolute POSIX URL alone', function (): void {
    expect(ComposerPathRepository::resolve('/srv/site', '/srv/sources/forms'))
        ->toBe('/srv/sources/forms');
});

it('leaves a Windows drive URL alone, in either slash', function (): void {
    expect(ComposerPathRepository::resolve('C:/site', 'D:/sources/forms'))
        ->toBe('D:/sources/forms')
        ->and(ComposerPathRepository::resolve('C:/site', 'D:\\sources\\forms'))
        ->toBe('D:/sources/forms');
});

it('joins a relative URL onto the base path', function (): void {
    expect(ComposerPathRepository::resolve('/srv/site', 'plugins-dev/magna/forms'))
        ->toBe('/srv/site/plugins-dev/magna/forms')
        ->and(ComposerPathRepository::resolve('C:\\site', 'plugins-dev/magna/forms'))
        ->toBe('C:/site/plugins-dev/magna/forms');
});

it('keeps a sibling checkout relative, for the caller to resolve', function (): void {
    // "../magna-plugin-sdk" is how a working copy wires the SDK. Nothing here
    // flattens the dots: realpath() is the caller's business, because a URL may
    // legitimately name a directory that does not exist.
    expect(ComposerPathRepository::resolve('/srv/site', '../magna-plugin-sdk'))
        ->toBe('/srv/site/../magna-plugin-sdk');
});

it('does not leave a trailing slash for a caller to compare around', function (): void {
    expect(ComposerPathRepository::resolve('/srv/site/', 'plugins-dev/magna/forms/'))
        ->toBe('/srv/site/plugins-dev/magna/forms');
});
