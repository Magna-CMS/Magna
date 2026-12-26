<?php

declare(strict_types=1);

use Tests\Support\CloneScanner;

/**
 * The duplication ratchet.
 *
 * Copy-paste is how an AI-assisted codebase rots fastest: each paste works,
 * reviews clean in isolation, and the third copy is where the bug fix misses
 * one. This test makes every clone a decision instead of an accident — a
 * detected clone is either extracted or accepted below WITH A REASON, and an
 * accepted clone that stops existing must leave the list. The list only
 * shrinks or is consciously re-justified; it never absorbs new entries as a
 * way past a red test.
 *
 * What counts as a clone, the thresholds, and why identifiers stay literal
 * are CloneScanner's contract (75 normalised tokens, variable names folded).
 * The scan deliberately skips tests/ and database/ — tests repeat set-up as
 * a feature, and migration boilerplate is the framework's shape — and covers
 * first-party plugins (plugins-dev/magna/*) alongside core.
 *
 * Client and sibling products (embhas, roya, lekha, jish-44, …) are out of
 * scope, for the reason release-gates.php moved from the Plugins glob to the
 * FirstPartyPlugins suite in 1.4.8: a core release is not gated on other
 * products. Their clones are their own repos' business, so they leave the
 * scan rather than earning entries here.
 *
 * Keys are content-addressed: `<fingerprint> <fileA> <-> <fileB>`, where the
 * fingerprint hashes the clone's normalised token text. Editing either copy
 * changes the fingerprint, so a stale entry fails and the acceptance has to
 * be re-earned. On CI plugins-dev is absent; entries whose files are not on
 * disk are ignored rather than reported stale, so the same list serves both
 * environments.
 */
function duplicationRoot(): string
{
    return str_replace('\\', '/', dirname(__DIR__, 3));
}

function duplicationScanSet(): array
{
    $base = duplicationRoot();
    $roots = [$base.'/src/Magna', $base.'/app'];

    // First-party only — see the docblock above.
    foreach (glob($base.'/plugins-dev/magna/*/src') ?: [] as $pluginSrc) {
        if (str_contains($pluginSrc, 'quarantine')) {
            continue;
        }

        $roots[] = $pluginSrc;
    }

    $paths = [];
    $base .= '/';

    foreach ($roots as $root) {
        if (! is_dir($root)) {
            continue;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $paths[] = str_replace([$base, '\\'], ['', '/'], $file->getPathname());
            }
        }
    }

    sort($paths);

    return $paths;
}

it('treats every code clone as a decision, never an accident', function (): void {
    $accepted = [
        '08d89219d15f src/Magna/Delivery/OpenApi/DeliveryPaths.php <-> src/Magna/Delivery/OpenApi/DeliveryPaths.php' => 'OpenAPI path builders repeat response scaffolding by the nature of the document',
        '0f180f69b189 plugins-dev/magna/defence/src/Filament/Resources/DefenceEventResource.php <-> src/Magna/Admin/Resources/AuditLogResource.php' => 'parallel Filament table definitions across repos; Filament idiom, not logic',
        '0f180f69b189 plugins-dev/magna/defence/src/Filament/Resources/DefenceEventResource.php <-> src/Magna/Admin/Resources/BackupResource.php' => 'parallel Filament table definitions across repos; Filament idiom, not logic',
        '21867d724619 plugins-dev/magna/blog/src/Filament/Resources/CategoryResource.php <-> plugins-dev/magna/blog/src/Filament/Resources/TagResource.php' => 'intra-plugin duplication in magna/blog; extraction backlog for that plugin',
        '2b90be890f67 plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'intra-plugin duplication in magna/docs; extraction backlog for that plugin',
        '2e446f5c2ec3 plugins-dev/magna/blog/src/Webhooks/BlogWebhookDispatcher.php <-> src/Magna/Webhooks/WebhookDispatcher.php' => 'blog plugin mirrors the core dispatcher; exposing it through an SDK contract is a cross-repo API decision (deferred)',
        '2f8df98e1b31 plugins-dev/magna/devportal/src/Support/Icons.php <-> plugins-dev/magna/storefront/src/Support/Icons.php' => 'inline lucide icon renderer, repeated per plugin: devportal and storefront each ship as a standalone repo (storefront is private) and cannot import one another; the static-asset pipeline is mirrored per plugin and must stay independently deployable',
        '410a6a207661 plugins-dev/magna/devportal/src/Support/Assets.php <-> plugins-dev/magna/storefront/src/Support/Assets.php' => 'content-hashed asset URL helper, repeated per plugin: devportal and storefront each ship as a standalone repo (storefront is private) and cannot import one another; the static-asset pipeline is mirrored per plugin and must stay independently deployable',
        '41fec5e0abaf src/Magna/Content/FieldTypes/MarkdownField.php <-> src/Magna/Content/FieldTypes/TextareaField.php' => 'field-type family; parallel small classes are the FieldType contract working as designed',
        '543de9ac6377 plugins-dev/magna/blog/src/Filament/Resources/CategoryResource.php <-> plugins-dev/magna/blog/src/Filament/Resources/SeriesResource.php' => 'intra-plugin duplication in magna/blog; extraction backlog for that plugin',
        '543de9ac6377 plugins-dev/magna/blog/src/Filament/Resources/SeriesResource.php <-> plugins-dev/magna/blog/src/Filament/Resources/TagResource.php' => 'intra-plugin duplication in magna/blog; extraction backlog for that plugin',
        '59e5b8df8203 plugins-dev/magna/blog/src/Filament/Resources/PostResource/Pages/EditsPostInBuilder.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php' => 'cross-plugin duplication; shared-package extraction is tracked backlog',
        '59e5b8df8203 plugins-dev/magna/blog/src/Filament/Resources/PostResource/Pages/EditsPostInBuilder.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'cross-plugin duplication; shared-package extraction is tracked backlog',
        '638159984afb src/Magna/Admin/Resources/AuditLogResource.php <-> src/Magna/Admin/Resources/BackupResource.php' => 'parallel Filament table definitions; the shape is Filament idiom, not logic',
        '65a3d2718cdd src/Magna/Blocks/Livewire/BlockEditor.php <-> src/Magna/Delivery/Console/BenchSeedCommand.php' => 'bench seeder intentionally mirrors the editor default-block shape so benchmarks exercise real content',
        '70f3f1585013 src/Magna/Admin/Pages/PerformanceSettingsPage.php <-> src/Magna/Admin/Pages/SettingsPage.php' => 'the two settings pages share persist scaffolding; unifying them is the standing SettingsPage backlog',
        '750cb97ceacb plugins-dev/magna/marketplace/src/Models/LibraryAsset.php <-> plugins-dev/magna/pages/src/Render/Conditions/DocumentConditions.php' => 'cross-plugin duplication; shared-package extraction is tracked backlog',
        '8ba0cb3fe749 src/Magna/Content/FieldTypes/JsonField.php <-> src/Magna/Content/FieldTypes/RichtextField.php' => 'field-type family; parallel small classes are the FieldType contract working as designed',
        '8c52ff2f991a plugins-dev/magna/pages/src/Http/Controllers/BuilderSpaController.php <-> plugins-dev/magna/restaurant-finance/src/Http/Controllers/PortalController.php' => 'the SPA asset-serving shim, repeated per plugin that ships one; shared-package extraction is tracked backlog',
        '8d5d38e6b6ed plugins-dev/magna/devportal/src/Http/Controllers/AssetController.php <-> plugins-dev/magna/storefront/src/Http/Controllers/AssetController.php' => 'immutable-cache asset controller, repeated per plugin: devportal and storefront each ship as a standalone repo (storefront is private) and cannot import one another; the static-asset pipeline is mirrored per plugin and must stay independently deployable',
        '960ea5653158 plugins-dev/magna/dms/src/Http/Controllers/PortalController.php <-> plugins-dev/magna/pages/src/Http/Controllers/BuilderSpaController.php' => 'the SPA asset-serving shim, repeated per plugin that ships one; dms and pages are separate products, so shared-package extraction is tracked backlog',
        'a008876fde29 plugins-dev/magna/marketplace/src/Http/Controllers/CheckoutController.php <-> plugins-dev/magna/marketplace/src/Http/Controllers/CheckoutController.php' => 'intra-plugin duplication in magna/marketplace; extraction backlog for that plugin',
        'a86c4b45533e plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'intra-plugin duplication in magna/docs; extraction backlog for that plugin',
        'b03ef489d22a plugins-dev/magna/restaurant-finance/src/Http/Controllers/GroupConsoleController.php <-> plugins-dev/magna/restaurant-finance/src/Http/Controllers/OrderController.php' => 'intra-plugin duplication in magna/restaurant-finance; extraction backlog for that plugin',
        'b60c6d67e649 plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'intra-plugin duplication in magna/docs; extraction backlog for that plugin',
        'b8fc674e5931 plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'intra-plugin duplication in magna/docs; extraction backlog for that plugin',
        'be6f8819805f plugins-dev/magna/marketplace/src/Services/RazorpayGateway.php <-> plugins-dev/magna/marketplace/src/Services/RazorpayGateway.php' => 'intra-plugin duplication in magna/marketplace; extraction backlog for that plugin',
        'bea67ad56036 src/Magna/Backup/BackupPlanPersister.php <-> src/Magna/Settings/GeneralSettingsPersister.php' => 'GeneralSettingsPersister was modelled on BackupPlanPersister by instruction; the shared shape is the precedent working',
        'cfe37b9d3478 plugins-dev/magna/plugin-manager/src/ZipSafeExtractor.php <-> src/Magna/Licensing/PackageExtractor.php' => 'zip-entry safety checks deliberately mirrored: plugin-manager is a standalone repo that cannot import core, and both sides must stay independently safe',
        'd52c1c8f3c37 src/Magna/Updater/UpdateHousekeeping.php <-> src/Magna/Updater/UpdateHousekeeping.php' => 'two prune passes over different directories; in-flight updater refactor owns this file',
        'e869a718904a src/Magna/Auth/ApiKey.php <-> src/Magna/Auth/MagnaToken.php' => 'two token models with the same hashing contract, kept separate so neither leaks the other via mass assignment',
        'f3e9fd2d76ed plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'intra-plugin duplication in magna/docs; extraction backlog for that plugin',
        'f5ab74b3eb1b plugins-dev/magna/blog/src/Filament/Resources/PostResource/Pages/PostSidebarSections.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/CreateDocPage.php' => 'cross-plugin duplication; shared-package extraction is tracked backlog',
        'f5ab74b3eb1b plugins-dev/magna/blog/src/Filament/Resources/PostResource/Pages/PostSidebarSections.php <-> plugins-dev/magna/docs/src/Filament/Resources/DocPageResource/Pages/EditDocPage.php' => 'cross-plugin duplication; shared-package extraction is tracked backlog',
        'ff64f4aa4483 plugins-dev/magna/pages/src/Render/BlockStyleMarkup.php <-> plugins-dev/magna/pages/src/Render/BuilderMarkup.php' => 'intra-plugin duplication in magna-cms/pages; extraction backlog for that plugin',
    ];

    $regions = (new CloneScanner)->scanFiles(duplicationScanSet());

    $found = [];

    foreach ($regions as $region) {
        $key = "{$region['fingerprint']} {$region['a']['file']} <-> {$region['b']['file']}";
        $found[$key] ??= $region;
    }

    // 1. Every clone on disk is an accepted clone.
    $unexpected = [];

    foreach ($found as $key => $region) {
        if (! array_key_exists($key, $accepted)) {
            $unexpected[] = sprintf(
                '%s  (%d tokens)  %s:%d-%d  <->  %s:%d-%d',
                $key,
                $region['tokens'],
                $region['a']['file'],
                $region['a']['from'],
                $region['a']['to'],
                $region['b']['file'],
                $region['b']['from'],
                $region['b']['to'],
            );
        }
    }

    expect($unexpected)->toBe([], "New duplication detected. Extract it into a shared collaborator, or accept it above with a reason:\n".implode("\n", $unexpected));

    // 2. Shrink-only: an accepted clone that no longer exists (extracted, or
    //    either copy edited) must leave the list. Entries whose files are not
    //    in this checkout (plugins on CI) are exempt, not stale.
    $stale = [];

    foreach (array_keys($accepted) as $key) {
        if (array_key_exists($key, $found)) {
            continue;
        }

        [, $pair] = explode(' ', $key, 2);
        [$fileA, $fileB] = explode(' <-> ', $pair);

        if (is_file(duplicationRoot().'/'.$fileA) && is_file(duplicationRoot().'/'.$fileB)) {
            $stale[] = $key;
        }
    }

    expect($stale)->toBe([], "Stale accepted-clone entries — the clone is gone or its content changed. Remove them (the list only shrinks):\n".implode("\n", $stale));
});
