<?php

declare(strict_types=1);

use Magna\Marketplace\PluginListing;

/**
 * The catalog fields that decide a plugin's delivery channel. A hosted-zip
 * plugin is installed through its licence; handing it to Composer can only
 * end in "could not be found in any version" — which is exactly what
 * happened to magna/defence in production when the client ignored them.
 */
it('parses the hosted_zip distribution lane', function (): void {
    $listing = PluginListing::fromArray([
        'package' => 'acme/defence',
        'name' => 'Acme Defence',
        'version' => '1.0.0',
        'compat' => '^1.0',
        'distribution' => 'hosted_zip',
        'claimable' => true,
    ]);

    expect($listing)->not->toBeNull()
        ->and($listing->distribution)->toBe('hosted_zip')
        ->and($listing->claimable)->toBeTrue();
});

it('defaults to the composer lane when the marketplace predates the field', function (): void {
    $listing = PluginListing::fromArray([
        'package' => 'acme/forum',
        'name' => 'Acme Forum',
        'version' => '1.0.0',
        'compat' => '^1.0',
    ]);

    expect($listing)->not->toBeNull()
        ->and($listing->distribution)->toBe('composer')
        // Unknown, never read as yes.
        ->and($listing->claimable)->toBeNull();
});

it('treats an unrecognised distribution value as composer', function (): void {
    $listing = PluginListing::fromArray([
        'package' => 'acme/forum',
        'name' => 'Acme Forum',
        'version' => '1.0.0',
        'compat' => '^1.0',
        'distribution' => 'carrier_pigeon',
        'claimable' => 'yes',
    ]);

    expect($listing)->not->toBeNull()
        ->and($listing->distribution)->toBe('composer')
        // A non-boolean claim flag is unknown, not yes.
        ->and($listing->claimable)->toBeNull();
});
