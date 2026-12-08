<?php

declare(strict_types=1);

namespace Magna\Admin\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Magna\Admin\Concerns\RequiresMagnaPages;
use Magna\Admin\Concerns\ShowsMarketplaceDetails;
use Magna\Licensing\Concerns\ChecksOutWithRazorpay;
use Magna\Licensing\LicenseClient;
use Magna\Licensing\LicenseInstaller;
use Magna\Marketplace\MarketplaceClient;
use Magna\Marketplace\PluginCatalogView;
use Magna\Marketplace\PluginListing;
use Magna\Support\Version;
use Magna\Themes\ThemeContent;
use Magna\Themes\ThemeContentUpdates;
use Magna\Themes\ThemeManager;
use Magna\Themes\ThemeManifest;
use Magna\Themes\ThemeZipInstaller;
use Magna\Updater\UpdateCheck;
use Magna\Updater\UpdateCheckClient;
use Throwable;

/**
 * Themes: what is installed, what is active, and what can be bought.
 *
 * A theme is presentation for whatever consumes the Delivery API — Magna
 * itself renders nothing from it. So "active" is a published fact rather
 * than a runtime binding, and switching one can never break the admin.
 *
 * Buying works exactly as it does for plugins (same trait, same gateway,
 * same webhook-settled order); only the install target differs, and that is
 * decided by the package's own manifest rather than by this page.
 */
class ThemesPage extends Page
{
    use ChecksOutWithRazorpay {
        // Kept under an alias: this page's onOrderSettled() runs it, then
        // imports demo content if "Include demo content" was ticked.
        onOrderSettled as installSettledOrder;
    }
    use RequiresMagnaPages;

    // "See more" on a Browse card: the full store listing in a modal.
    use ShowsMarketplaceDetails;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-swatch';

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Themes';

    protected static ?string $title = 'Themes';

    protected static ?int $navigationSort = 42;

    protected static ?string $slug = 'themes';

    protected string $view = 'magna::admin.themes';

    public string $activeTab = 'installed';

    /** @var list<array<string, mixed>> */
    public array $available = [];

    public bool $marketplaceUnreachable = false;

    /**
     * "Include demo content" ticked per marketplace theme, keyed by
     * ThemesPage::demoKey(package). Read once the theme is installed — by a
     * free claim, a trial or a purchase — to import its starter content.
     *
     * @var array<string, bool>
     */
    public array $withDemo = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $this->loadCatalog(false);
    }

    // The blade renders its own header, same as the Plugins page.
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $themes = $this->themes();
        $installed = $themes->installed();
        $activeName = $themes->active()?->name;
        $activeAddonNames = array_map(
            fn (ThemeManifest $a): string => $a->name,
            $themes->activeAddons(),
        );

        // What the check-in recorded for themes: a newer marketplace version
        // (rendered as an Update button) or one the licence no longer covers
        // (rendered as a renew prompt) — the same split the Plugins page makes.
        $checks = UpdateCheck::query()->where('type', 'theme')->get()->keyBy('slug');
        $updateFields = function (ThemeManifest $t) use ($checks): array {
            $check = $checks->get($t->name);

            // Both flags are answers to "is something newer than what was on
            // disk AT CHECK TIME", and a theme's files move independently of
            // the row — a zip upload, a manual copy into themes/, a restored
            // backup. Re-asking the question against the manifest this page is
            // already holding is what stops a stale row offering an update to
            // a version the site has, or has since moved past.
            if ($check === null || ! Version::isNewer($check->latest_version, $t->version)) {
                return ['update_version' => null, 'license_blocked_version' => null];
            }

            return [
                'update_version' => $check->update_available
                    ? PluginCatalogView::displayVersion($check->latest_version)
                    : null,
                'license_blocked_version' => $check->license_required
                    ? PluginCatalogView::displayVersion($check->latest_version)
                    : null,
            ];
        };

        $content = $themes->content();
        $updates = $themes->contentUpdates();

        return [
            'demoSupported' => $content->supported(),
            // What the last update left alone because the site had edited it,
            // per theme: [key, label] pairs for the Review list on its card.
            'kept' => array_map(
                fn (array $keys): array => array_map(
                    fn (string $key): array => ['key' => $key, 'label' => ThemeContentUpdates::label($key)],
                    $keys,
                ),
                array_filter(array_combine(
                    array_keys($installed),
                    array_map(fn (string $name): array => $updates->supported() ? $updates->kept($name) : [], array_keys($installed)),
                )),
            ),
            'installed' => array_map(
                fn (ThemeManifest $t): array => [
                    'name' => $t->name,
                    'display_name' => $t->displayName,
                    'description' => $t->description,
                    'version' => $t->version,
                    'version_label' => Version::label($t->version),
                    'author' => $t->author,
                    'tags' => $t->tags,
                    'homepage' => $t->homepage,
                    'active' => $t->name === $activeName,
                    'has_demo' => $content->available($t->name),
                ] + $updateFields($t),
                array_values(array_filter($installed, fn (ThemeManifest $t): bool => ! $t->isAddon())),
            ),
            // Addons apply automatically alongside their host — this list
            // shows WHAT applies and, for the inactive ones, why not.
            'addons' => array_map(
                fn (ThemeManifest $a): array => [
                    'name' => $a->name,
                    'display_name' => $a->displayName,
                    'description' => $a->description,
                    'version' => $a->version,
                    'version_label' => Version::label($a->version),
                    'extends' => (string) $a->extends,
                    'pairs_with' => $a->pairsWith,
                    'applies' => in_array($a->name, $activeAddonNames, true),
                ] + $updateFields($a),
                array_values(array_filter($installed, fn (ThemeManifest $t): bool => $t->isAddon())),
            ),
            // Anything already on disk is not for sale again.
            'available' => array_values(array_filter(
                $this->available,
                fn (array $t): bool => ! (is_string($t['name'] ?? null) && isset($installed[$t['name']])),
            )),
            'activeName' => $activeName,
        ];
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['installed', 'browse'], true) ? $tab : 'installed';
    }

    /**
     * Pull the marketplace's theme catalog — and, on a button press, run an
     * update check-in too.
     *
     * `$fresh` is what the Refresh button passes and what a page load does
     * not. A catalog response stands for an hour, so without it the button
     * re-read the cache and showed exactly what was already on screen: a
     * theme published to the marketplace minutes ago stayed missing from
     * Browse, and there was no way to correct that short of waiting out the
     * TTL or clearing the cache from a shell. A page load still reads the
     * cache, because opening a screen is not a request to re-fetch.
     *
     * The check-in matters because the Installed tab's "Update now" banner
     * reads update_checks rows, and only UpdateCheckClient::checkIn() writes
     * those — on its 12-hour schedule. Without it, Refresh rebuilt Browse and
     * left the banner stale, which is the one thing the button is pressed
     * for; and since Browse hides installed themes, the click looked like a
     * no-op. A page load still never checks in, for the same reason it never
     * re-fetches.
     */
    public function refreshCatalog(UpdateCheckClient $updates, bool $fresh = false): void
    {
        $this->loadCatalog($fresh);

        if (! $fresh) {
            return;
        }

        // A dead network or a throttled manager (the check-in endpoint is
        // rate-limited server-side) degrades to a catalog-only refresh with a
        // warning — never a broken page.
        try {
            $checkedIn = $updates->checkIn() !== null;
        } catch (Throwable) {
            $checkedIn = false;
        }

        if ($this->marketplaceUnreachable || ! $checkedIn) {
            Notification::make()
                ->title('Could not reach the marketplace — showing what is known.')
                ->warning()
                ->send();

            return;
        }

        $updatesFound = UpdateCheck::query()
            ->where('type', 'theme')
            ->where('update_available', true)
            ->count();

        Notification::make()
            ->title('Catalog refreshed — '.count($this->available).' theme'.(count($this->available) === 1 ? '' : 's').' in the marketplace.')
            ->body(match (true) {
                $updatesFound === 1 => 'One installed theme has an update.',
                $updatesFound > 1 => $updatesFound.' installed themes have updates.',
                default => null,
            })
            ->success()
            ->send();
    }

    private function loadCatalog(bool $fresh): void
    {
        $client = app(MarketplaceClient::class);

        if ($fresh) {
            $client->clearCache();
        }

        $catalog = $client->themes();

        $this->marketplaceUnreachable = $catalog === [] && $client->wasUnreachable();

        $this->available = array_map(fn (PluginListing $l): array => [
            'name' => $l->package,
            'display_name' => $l->name,
            'description' => $l->shortDescription,
            'author' => $l->author ?? '',
            'version' => $l->version,
            'version_label' => Version::label($l->version),
            'icon' => $l->icon,
            'cover' => $l->cover,
            'rating' => $l->rating,
            'ratings_count' => $l->ratingsCount,
            'is_paid' => $l->isPaid(),
            'currency' => $l->currency,
            'prices' => $l->prices,
            'trial_enabled' => $l->trialEnabled && $l->isPaid(),
            'claimable' => $l->claimable,
            'trial_days' => $l->trialDays,
        ], $catalog);
    }

    public function activate(string $name): void
    {
        try {
            $theme = $this->themes()->activate($name);
        } catch (Throwable $e) {
            Notification::make()->title('Could not activate that theme')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($theme->displayName.' is now the active theme.')->success()->send();
    }

    public function deactivate(): void
    {
        $this->themes()->deactivate();

        Notification::make()
            ->title('No theme is active')
            ->body('Anything reading the Delivery API will fall back to its own defaults.')
            ->success()
            ->send();
    }

    /**
     * Get a free theme from the Browse tab: claim its zero-cost licence into
     * the connected Magna Account, then install it — one click, the same
     * signed archive pipe a purchase uses.
     *
     * Services arrive by Livewire method injection rather than container
     * lookups: this file's lookup count is pinned by the architecture ratchet.
     */
    public function getFree(string $package, LicenseClient $client, LicenseInstaller $installer, MarketplaceClient $marketplace): void
    {
        if (! $this->requireConnectedAccount('A free theme is still added to your Magna Account, so connect one first.')) {
            return;
        }

        $result = $client->claimFree($package);

        if ($result['ok'] !== true) {
            Notification::make()
                ->title('Could not get this theme')
                ->body(is_string($result['message'] ?? null) ? $result['message'] : 'The marketplace refused this request.')
                ->danger()
                ->send();

            return;
        }

        $client->forgetCache();

        // The licence the claim returned — idempotent, so on a repeat claim
        // it is the usable one the account already holds, not merely the
        // newest wallet row (which could be an older, revoked one). The
        // wallet is the fallback for a reply without an id.
        $license = is_array($result['license'] ?? null) ? $result['license'] : [];
        $claimedId = $license['id'] ?? null;
        $licenseId = is_numeric($claimedId) ? (int) $claimedId : $this->walletLicenseIdFor($package);

        if ($licenseId === null) {
            Notification::make()
                ->title('Added to your Magna Account')
                ->body('Install it from the Account Centre.')
                ->success()
                ->send();

            return;
        }

        try {
            $message = $installer->installLicense($licenseId, $package);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Added to your account — but the install did not finish')
                ->body($e->getMessage().' Install it from the Account Centre.')
                ->warning()
                ->send();

            return;
        }

        $marketplace->clearCache();

        Notification::make()->title($message)->body($this->afterInstall($package) ?? 'Activate it under Installed when you are ready.')->success()->send();

        $this->replaceUrl(static::getUrl(), 800);
    }

    /**
     * The theme page's half of a settled purchase or started trial: install,
     * then — if "Include demo content" was ticked — import its demo content.
     * Replaces ChecksOutWithRazorpay's default, which knows nothing of demos.
     */
    protected function onOrderSettled(int $licenseId, string $productSlug): void
    {
        $this->installSettledOrder($licenseId, $productSlug);

        // Only once the theme is really on disk: a failed install has already
        // said so, and its demo content has nothing to belong to.
        if ($this->themes()->find($productSlug) === null) {
            return;
        }

        $note = $this->afterInstall($productSlug);

        if ($note !== null) {
            Notification::make()->title('Demo content')->body($note)->info()->send();
        }
    }

    /**
     * Import an installed theme's demo content on request — the Installed
     * card's button, and what "Include demo content" does after an install.
     * Adds only what the site lacks; never changes existing content.
     */
    public function importDemoContent(string $name): void
    {
        try {
            $totals = $this->themes()->content()->import($name, $this->actorId());
        } catch (Throwable $e) {
            Notification::make()->title('Demo content was not imported')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title('Demo content imported')
            ->body(ThemeContent::summary($totals).' Activate the theme to see it.')
            ->success()
            ->send();
    }

    /** The withDemo key for a package — Livewire model paths cannot carry a slash. */
    public static function demoKey(string $package): string
    {
        return str_replace('/', '__', $package);
    }

    /**
     * After an install: import the demo content if it was asked for. Returns
     * a line for the success notification, or null when nothing was asked.
     * A failed import never reads as a failed install — the theme is in.
     */
    private function afterInstall(string $package): ?string
    {
        $key = self::demoKey($package);

        if (($this->withDemo[$key] ?? false) !== true) {
            return null;
        }

        unset($this->withDemo[$key]);

        try {
            $totals = $this->themes()->content()->import($package, $this->actorId());
        } catch (Throwable $e) {
            return 'The theme is installed, but its demo content was not: '.$e->getMessage();
        }

        return 'Demo content: '.ThemeContent::summary($totals).' Activate the theme to see it.';
    }

    private function actorId(): ?string
    {
        $id = auth()->id();

        return $id === null ? null : (string) $id;
    }

    /**
     * Fetch and apply the newer version the check-in reported.
     *
     * A marketplace theme arrives through a licence grant — bought, trialled,
     * or claimed for free with getFree() — so unlike PluginsPage::update()
     * there is no re-enable fallback: the licence is the route to the bytes,
     * and LicenseInstaller::update() hands them to ThemeInstaller, which
     * swaps the files in place and carries the theme's content onto the
     * site. A zip upload takes the same ThemeInstaller route.
     */
    public function update(string $name): void
    {
        try {
            $message = app(LicenseInstaller::class)->update($name);

            // The installer puts anything the operator has to ACT on after a
            // newline — today, that a theme shipping site content needs its
            // kit applied as a second step. A toast whose title is three
            // sentences long is a toast nobody reads to the end.
            // "\n", not PHP_EOL: the installer writes a literal \n, and
            // PHP_EOL is "\r\n" on Windows — which would match nothing and
            // print the whole notice as the title on exactly the machines
            // this is developed on.
            [$title, $body] = array_pad(explode("\n", $message, 2), 2, null);

            // Persistent: the body now says what happened to the site's pages,
            // which is worth more than the few seconds a toast stays up.
            Notification::make()->title($title)->body($body)->success()->persistent()->send();
        } catch (Throwable $e) {
            // Logged as well as shown, for the same reason as the Plugins
            // page: a toast leaves no server-side trace of a refused grant.
            Log::warning('Theme update failed.', [
                'theme' => $name,
                'reason' => $e->getMessage(),
            ]);

            Notification::make()->title('Update failed')->body($e->getMessage())->danger()->send();
        }
    }

    /**
     * "Upload theme": install a theme from a zip, or update an installed one
     * from it — files and content, the same route a marketplace update takes
     * (ThemeZipInstaller). Gated on plugins.manage, not settings.manage: a
     * theme's views are code this site will run.
     */
    public function uploadThemeAction(): Action
    {
        return Action::make('uploadTheme')
            ->label('Upload theme')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->authorize(fn (): bool => auth()->user()?->can('plugins.manage') ?? false)
            ->modalHeading('Upload a theme')
            ->modalDescription('Installs a new theme, or updates an installed one in place. On an update, pages nobody edited follow the theme; pages your team changed are kept and listed for review.')
            ->form([
                FileUpload::make('zip')
                    ->label('Theme zip')
                    ->required()
                    ->storeFiles(false)
                    ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed'])
                    ->maxSize(51200)
                    ->helperText('A theme.json at its root (or inside one wrapping folder). Its code is checked before anything is installed.'),
            ])
            ->action(function (array $data, ThemeZipInstaller $installer): void {
                /** @var TemporaryUploadedFile $file */
                $file = $data['zip'];

                try {
                    $message = $installer->install((string) $file->getRealPath(), $this->actorId());
                } catch (Throwable $e) {
                    Notification::make()->title('The theme was not installed')->body($e->getMessage())->danger()->send();

                    return;
                }

                [$title, $body] = array_pad(explode("\n", $message, 2), 2, null);
                Notification::make()->title($title)->body($body)->success()->persistent()->send();
            });
    }

    /**
     * "Use theme version" for entries the last update kept because the site
     * had edited them — one entry, or all of a theme's when $key is null.
     * The replaced version stays in the page's history.
     */
    public function useThemeVersion(string $name, ?string $key = null): void
    {
        try {
            $count = $this->themes()->contentUpdates()->useThemeVersion($name, $key === null ? null : [$key], $this->actorId());
        } catch (Throwable $e) {
            Notification::make()->title('Nothing was replaced')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title($count === 1 ? 'Replaced with the theme\'s version.' : 'Replaced '.$count.' with the theme\'s versions.')
            ->body('The previous version is in the page\'s history if you need it back.')
            ->success()
            ->send();
    }

    public function remove(string $name): void
    {
        try {
            $this->themes()->remove($name);
        } catch (Throwable $e) {
            Notification::make()->title('Could not remove that theme')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title('Theme removed.')->success()->send();
    }

    // A Livewire page cannot constructor-inject, and the app() ratchet in
    // ArchitectureTest holds this file to a pinned count — one gateway for
    // the manager every action needs keeps that count flat.
    private function themes(): ThemeManager
    {
        return app(ThemeManager::class);
    }

    // buy(), startTrial(), onOrderSettled() and requireConnectedAccount()
    // live in ChecksOutWithRazorpay — this page only supplies its copy.

    protected function purchaseNeedsAccountBecause(): ?string
    {
        return 'A theme licence belongs to your Magna Account, so connect one before buying.';
    }

    protected function trialNeedsAccountBecause(): ?string
    {
        return 'A theme licence belongs to your Magna Account, so connect one before buying.';
    }
}
