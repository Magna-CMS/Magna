<?php

declare(strict_types=1);

namespace Magna\Marketplace;

use Composer\Semver\Semver;

/**
 * An immutable catalog entry returned by the marketplace API. Mirrors the
 * PluginSummary shape in the v1 API contract.
 */
final class PluginListing
{
    /**
     * @param  list<string>  $categories
     * @param  list<string>  $permissions
     * @param  array<string, int>  $prices  term => price in minor units
     */
    public function __construct(
        public readonly string $package,
        public readonly string $name,
        public readonly string $shortDescription,
        public readonly string $version,
        public readonly string $compat,
        public readonly ?string $icon = null,
        public readonly array $categories = [],
        public readonly ?string $author = null,
        public readonly ?int $installs = null,
        public readonly array $permissions = [],
        public readonly ?float $rating = null,
        public readonly int $ratingsCount = 0,
        public readonly ?string $website = null,
        // Commerce, absent from marketplaces older than the licence engine.
        // Every field below defaults to what a free plugin looks like, so an
        // older catalog still lists correctly instead of half-rendering a
        // price nobody can pay.
        public readonly string $productType = 'plugin',
        public readonly string $pricingModel = 'free',
        public readonly bool $licenseRequired = false,
        public readonly string $currency = 'INR',
        public readonly array $prices = [],
        public readonly bool $trialEnabled = false,
        public readonly ?int $trialDays = null,
        public readonly int $seatLimit = 1,
        // Publisher trust, as the marketplace records it. `official` means the
        // registry itself vouches for the developer account that published this
        // (Magna's own team, or whoever runs the registry a site is pointed at);
        // `verified` is the weaker "identity checked" badge. Both default to
        // false, so a catalog that predates the field — or a registry that
        // simply doesn't grant badges — reads as an ordinary third-party
        // listing rather than claiming trust it never asserted.
        public readonly bool $official = false,
        public readonly bool $verified = false,
        // A free theme or free hosted-zip plugin the account can claim and
        // install right now. Null when the marketplace predates the field
        // (and so has no claim endpoint) — "unknown", never read as yes.
        public readonly ?bool $claimable = null,
        // composer | hosted_zip — how the bytes reach a site. A hosted-zip
        // product lives on the hub, not on Packagist, so Composer must never
        // be asked to install it. Defaults to composer for marketplaces that
        // predate the field, which is also the only thing they could serve.
        public readonly string $distribution = 'composer',
        // The lead screenshot — a theme card's preview image. Null when the
        // listing has none or the marketplace predates the field.
        public readonly ?string $cover = null,
    ) {}

    /**
     * Whether this product is sold rather than pulled straight from Composer.
     *
     * A paid listing with no usable price is treated as not-for-sale: the
     * buyer would otherwise be shown a button the gateway refuses.
     */
    public function isPaid(): bool
    {
        return $this->pricingModel === 'paid' && $this->prices !== [];
    }

    /**
     * Build a listing from a raw API entry. Returns null when required fields
     * are missing or malformed, so callers can skip bad catalog rows safely.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $package = $data['package'] ?? null;
        $name = $data['name'] ?? null;
        $version = $data['version'] ?? null;
        $compat = $data['compat'] ?? null;

        if (! is_string($package) || ! is_string($name) || ! is_string($version) || ! is_string($compat)) {
            return null;
        }

        // Package must be a valid vendor/package identifier — this is the value
        // that would later be handed to `composer require`, so validate it hard.
        if (! preg_match('#^[a-z0-9]([a-z0-9_-]*[a-z0-9])?/[a-z0-9]([a-z0-9_-]*[a-z0-9])?$#', $package)) {
            return null;
        }

        $categories = [];
        if (is_array($data['categories'] ?? null)) {
            $categories = array_values(array_filter($data['categories'], 'is_string'));
        }

        $permissions = [];
        if (is_array($data['permissions'] ?? null)) {
            $permissions = array_values(array_filter($data['permissions'], 'is_string'));
        }

        $rating = $data['rating'] ?? null;

        // Prices arrive as term => minor units. Anything non-numeric or
        // non-positive is dropped here rather than defended against at every
        // render site.
        $prices = [];
        if (is_array($data['prices'] ?? null)) {
            foreach ($data['prices'] as $term => $price) {
                if (is_string($term) && is_numeric($price) && (int) $price > 0) {
                    $prices[$term] = (int) $price;
                }
            }
        }

        return new self(
            package: $package,
            name: $name,
            shortDescription: is_string($data['shortDescription'] ?? null) ? $data['shortDescription'] : '',
            version: $version,
            compat: $compat,
            icon: is_string($data['icon'] ?? null) && preg_match('#^https?://#i', $data['icon']) === 1 ? $data['icon'] : null,
            categories: $categories,
            author: is_string($data['author'] ?? null) ? $data['author'] : null,
            installs: is_int($data['installs'] ?? null) ? $data['installs'] : null,
            permissions: $permissions,
            rating: is_int($rating) || is_float($rating) ? (float) $rating : null,
            ratingsCount: is_int($data['ratingsCount'] ?? null) ? $data['ratingsCount'] : 0,
            website: is_string($data['website'] ?? null) ? $data['website'] : null,
            productType: ($data['productType'] ?? null) === 'theme' ? 'theme' : 'plugin',
            pricingModel: ($data['pricingModel'] ?? null) === 'paid' ? 'paid' : 'free',
            licenseRequired: (bool) ($data['licenseRequired'] ?? false),
            currency: is_string($data['currency'] ?? null) && $data['currency'] !== '' ? $data['currency'] : 'INR',
            prices: $prices,
            trialEnabled: (bool) ($data['trialEnabled'] ?? false),
            trialDays: is_numeric($data['trialDays'] ?? null) ? (int) $data['trialDays'] : null,
            seatLimit: is_numeric($data['seatLimit'] ?? null) ? max(1, (int) $data['seatLimit']) : 1,
            official: ($data['official'] ?? null) === true,
            verified: ($data['verified'] ?? null) === true,
            claimable: is_bool($data['claimable'] ?? null) ? $data['claimable'] : null,
            distribution: ($data['distribution'] ?? null) === 'hosted_zip' ? 'hosted_zip' : 'composer',
            cover: is_string($data['cover'] ?? null) && preg_match('#^https?://#i', $data['cover']) === 1 ? $data['cover'] : null,
        );
    }

    /** Whether this plugin's `compat` constraint is satisfied by the given core version. */
    public function isCompatibleWith(string $coreVersion): bool
    {
        try {
            return Semver::satisfies($coreVersion, $this->compat);
        } catch (\Throwable) {
            return false;
        }
    }
}
