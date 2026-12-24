<?php

declare(strict_types=1);

namespace Magna\Admin\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Magna\Admin\Concerns\RoutesCatalogInstalls;
use Magna\Admin\Concerns\ShowsMarketplaceDetails;
use Magna\Admin\Concerns\SubmitsPluginFeedback;
use Magna\Admin\Concerns\TracksPluginInstalls;
use Magna\Licensing\Concerns\ChecksOutWithRazorpay;
use Magna\Licensing\Concerns\ClaimsFreeProducts;
use Magna\Licensing\LicenseClient;
use Magna\Licensing\LicenseInstaller;
use Magna\Licensing\LicenseStore;
use Magna\Marketplace\MarketplaceClient;
use Magna\Marketplace\PathInstallDetector;
use Magna\Marketplace\PluginCatalogView;
use Magna\Marketplace\PluginInstallStarter;
use Magna\Plugins\Exceptions\PluginCompatibilityException;
use Magna\Plugins\Exceptions\PluginNotFoundException;
use Magna\Plugins\PluginManager;
use Magna\Updater\UpdateCheck;
use Magna\Updater\UpdateCheckClient;
use Throwable;

class PluginsPage extends Page
{
    // Buying a paid plugin: open the order, show the gateway, wait for the
    // webhook. onOrderSettled() below is this page's half of it.
    use ChecksOutWithRazorpay;

    // Install for a claimable (licence-delivered, free) catalog plugin:
    // claim the zero-cost licence, then install through the signed pipe.
    use ClaimsFreeProducts;

    // Install clicks routed by delivery channel: licence pipe or Composer.
    use RoutesCatalogInstalls;

    // "See more" on a catalog card: the full store listing in a modal.
    use ShowsMarketplaceDetails;
    use SubmitsPluginFeedback;
    use TracksPluginInstalls;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Plugins';

    protected static ?int $navigationSort = 40;

    protected string $view = 'magna::admin.plugins';

    // ── Raw data ──────────────────────────────────────────────────────────────

    /** @var list<array<string, mixed>> */
    public array $installed = [];

    /** @var list<array<string, mixed>> */
    public array $available = [];

    /** True when the "Add New" tab's empty state is due to a failed marketplace fetch, not a genuinely empty catalog. */
    public bool $marketplaceUnreachable = false;

    // ── UI state ──────────────────────────────────────────────────────────────

    public string $activeTab = 'installed';

    public string $searchInstalled = '';

    public string $searchAvailable = '';

    public string $statusFilter = 'all';

    /** @var list<string> */
    public array $selectedPlugins = [];

    public string $bulkAction = '';

    // Confirmation target for modal actions
    public ?string $pendingPluginName = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        $this->refreshPlugins();
    }

    // Suppress Filament's default h1 — we render our own page header in the blade.
    public function getHeading(): string|Htmlable
    {
        return '';
    }

    // ── View data (called by Filament on every Livewire render) ──────────────

    protected function getViewData(): array
    {
        $filteredInstalled = $this->filteredInstalled();

        $searchAvail = strtolower(trim($this->searchAvailable));
        $filteredAvailable = $searchAvail === '' ? $this->available : array_values(array_filter(
            $this->available,
            fn (array $p): bool => $this->matchesSearch($p, $searchAvail),
        ));

        $counts = [
            'all' => count($this->installed),
            'active' => count(array_filter($this->installed, fn ($p) => (bool) $p['enabled'])),
            'inactive' => count(array_filter($this->installed, fn ($p) => ! (bool) $p['enabled'])),
            'update' => count(array_filter($this->installed, fn ($p) => $p['update_version'] !== null)),
        ];

        $filteredNames = $this->currentFilteredNames();
        $allSelected = $filteredNames !== []
            && count(array_intersect($this->selectedPlugins, $filteredNames)) === count($filteredNames);

        $installProgress = $this->installProgress();

        return compact('filteredInstalled', 'filteredAvailable', 'counts', 'filteredNames', 'allSelected', 'installProgress');
    }

    // ── Tab / filter controls ─────────────────────────────────────────────────

    public function setTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['installed', 'addnew'], true) ? $tab : 'installed';
        $this->selectedPlugins = [];
    }

    public function setStatusFilter(string $filter): void
    {
        $this->statusFilter = in_array($filter, ['all', 'active', 'inactive', 'update'], true) ? $filter : 'all';
        $this->selectedPlugins = [];
    }

    public function toggleSelectAll(): void
    {
        $filteredNames = $this->currentFilteredNames();
        $allSelected = $filteredNames !== []
            && count(array_intersect($this->selectedPlugins, $filteredNames)) === count($filteredNames);

        if ($allSelected) {
            $this->selectedPlugins = array_values(array_diff($this->selectedPlugins, $filteredNames));
        } else {
            $this->selectedPlugins = array_values(
                array_unique([...$this->selectedPlugins, ...$filteredNames])
            );
        }
    }

    public function applyBulkAction(): void
    {
        if ($this->bulkAction === '' || $this->selectedPlugins === []) {
            return;
        }

        $action = $this->bulkAction;
        $names = $this->selectedPlugins;
        $count = count($names);

        foreach ($names as $name) {
            try {
                match ($action) {
                    'activate' => $this->pluginManager()->enable($name),
                    'deactivate' => $this->pluginManager()->disable($name),
                    'delete' => $this->pluginManager()->uninstall($name),
                    default => null,
                };
            } catch (Throwable) {
                // Continue with the rest even if one fails
            }
        }

        $label = match ($action) {
            'activate' => 'enabled',
            'deactivate' => 'disabled',
            'delete' => 'uninstalled',
            default => 'processed',
        };

        Notification::make()->title("{$count} plugin(s) {$label}.")->success()->send();
        $url = static::getUrl();
        $this->replaceUrl($url, 400);
    }

    // ── Direct (non-confirmatory) plugin actions ───────────────────────────────

    public function enable(string $name): void
    {
        try {
            $this->pluginManager()->enable($name);
            Notification::make()->title('Plugin enabled.')->success()->send();
            $url = static::getUrl();
            $this->replaceUrl($url, 400);
        } catch (PluginCompatibilityException $e) {
            Notification::make()->title('Incompatible plugin')->body($e->getMessage())->danger()->send();
        } catch (Throwable $e) {
            Notification::make()->title('Failed to enable plugin')->body($e->getMessage())->danger()->send();

            // A failed install rolls its record back, but this component still
            // renders the list from before — offering Enable/Uninstall for a
            // plugin that no longer exists. Re-query so the ghost row is gone
            // without the admin needing a hard refresh.
            $this->refreshPlugins();
        }
    }

    public function disable(string $name): void
    {
        try {
            $this->pluginManager()->disable($name);
            Notification::make()->title('Plugin disabled.')->success()->send();
            $url = static::getUrl();
            $this->replaceUrl($url, 400);
        } catch (Throwable $e) {
            Notification::make()->title('Failed to disable plugin')->body($e->getMessage())->danger()->send();
        }
    }

    public function update(string $name): void
    {
        try {
            // A licensed plugin updates by fetching entitled bytes, not by
            // re-reading what is already on disk: its new version lives on
            // the marketplace and only the licence can authorise the
            // download. Re-enabling alone would report "updated" while
            // changing nothing — the failure mode this branch exists to
            // prevent.
            if (app(LicenseStore::class)->get($name) !== null) {
                $message = app(LicenseInstaller::class)->update($name);
                Notification::make()->title($message)->success()->send();
                $url = static::getUrl();
                $this->replaceUrl($url, 400);

                return;
            }

            // A plugin the marketplace has a newer version of lives on
            // Packagist, not on this disk: re-enabling would re-read the
            // version already installed and report success without changing
            // anything, which is what this branch used to do. Fetching it is
            // the same pinned `composer require` an install runs, so it goes
            // through the same queue-with-inline-fallback machinery.
            if ($this->marketplaceOffersUpdate($name)) {
                // A plugin installed from a local folder cannot be moved to a
                // release by Composer — that folder's repository outranks
                // every other one, so the pinned require always dies with a
                // resolver error nobody on the admin side can act on. Say what
                // is going on and run nothing.
                if (app(PathInstallDetector::class)->isPathInstalled($name)) {
                    Notification::make()
                        ->title(PathInstallDetector::noticeTitle())
                        ->body(PathInstallDetector::noticeBody($this->installedDisplayName($name)))
                        ->warning()
                        ->persistent()
                        ->send();

                    return;
                }

                if (! app(PluginInstallStarter::class)->start($name, update: true)) {
                    Notification::make()
                        ->title("Can't update that")
                        ->body('That is not a valid vendor/package name.')
                        ->danger()
                        ->send();

                    return;
                }

                $this->trackInstall($name);

                Notification::make()->title("Queued {$name} for update…")->send();

                return;
            }

            // Nothing to fetch: the newer files are already on disk (a
            // plugins-dev plugin someone replaced). Re-enable syncs the version
            // from the manifest and re-runs any new migrations.
            $this->pluginManager()->enable($name);
            Notification::make()->title('Plugin updated.')->success()->send();
            $url = static::getUrl();
            $this->replaceUrl($url, 400);
        } catch (Throwable $e) {
            // Logged as well as shown. A toast is gone in six seconds and lives
            // only in the browser that saw it, so a failed update used to leave
            // no trace anywhere on the server — which is exactly the evidence
            // needed to work out why a licensed download was refused.
            Log::warning('Plugin update failed.', [
                'plugin' => $name,
                'reason' => $e->getMessage(),
            ]);

            Notification::make()->title('Update failed')->body($e->getMessage())->danger()->send();
        }
    }

    /**
     * Whether the newer version is one the marketplace holds rather than one
     * already sitting on disk. Reads the same check-in row the page's amber
     * "Version X is available" banner is drawn from, so the button can never
     * promise a fetch the catalog does not actually offer.
     */
    private function marketplaceOffersUpdate(string $name): bool
    {
        return UpdateCheck::query()
            ->where('type', 'plugin')
            ->where('slug', $name)
            ->where('update_available', true)
            ->whereNotNull('latest_version')
            ->exists();
    }

    // ── Confirmation-gated actions ─────────────────────────────────────────────

    public function requestInstall(string $name): void
    {
        $this->pendingPluginName = $name;
        $this->mountAction('install');
    }

    public function requestUninstall(string $name): void
    {
        $this->pendingPluginName = $name;
        $this->mountAction('uninstall');
    }

    public function requestPurge(string $name): void
    {
        $this->pendingPluginName = $name;
        $this->mountAction('purge');
    }

    // ── Filament action definitions ────────────────────────────────────────────

    public function installAction(): Action
    {
        return Action::make('install')
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-shield-check')
            ->modalHeading(fn (): string => 'Install '.$this->pendingDisplayName().'?')
            ->modalDescription(fn (): HtmlString => $this->installModalBody())
            ->modalSubmitActionLabel('Allow & install')
            ->modalCancelActionLabel('Cancel')
            ->color('primary')
            ->action(function (LicenseClient $licenses, LicenseInstaller $installer, MarketplaceClient $marketplace): void {
                $package = $this->pendingPluginName ?? '';
                $this->pendingPluginName = null;

                if ($package === '') {
                    return;
                }

                // Licence-delivered rows (claimable, licence-gated, hosted
                // zip) never reach Composer — see RoutesCatalogInstalls.
                if ($this->startLicensedInstall($package, $licenses, $installer, $marketplace)) {
                    return;
                }

                // Queue the install to run in the background; multiple installs
                // are processed one at a time by the installer's lock. The
                // starter also records the package, so pollInstalls() can run
                // the install itself if no queue worker ever takes the job.
                if (! app(PluginInstallStarter::class)->start($package)) {
                    Notification::make()
                        ->title("Can't install that")
                        ->body('That is not a valid vendor/package name.')
                        ->danger()
                        ->send();

                    return;
                }

                $this->trackInstall($package);

                Notification::make()->title("Queued {$package} for installation…")->send();
            });
    }

    // ── Storefront ────────────────────────────────────────────────────────────
    // buy(), startTrial(), onOrderSettled() and requireConnectedAccount()
    // live in ChecksOutWithRazorpay — this page only supplies its copy.

    protected function purchaseNeedsAccountBecause(): ?string
    {
        return 'Buying a plugin needs a Magna Account — that is who the licence belongs to.';
    }

    protected function trialNeedsAccountBecause(): ?string
    {
        return 'A trial is issued to your Magna Account, so connect one first.';
    }

    private function installedDisplayName(string $name): string
    {
        $plugin = collect($this->installed)->firstWhere('name', $name);
        $display = is_array($plugin) ? ($plugin['display_name'] ?? null) : null;

        return is_string($display) && $display !== '' ? $display : $name;
    }

    private function pendingDisplayName(): string
    {
        $name = $this->availableField($this->pendingPluginName ?? '', 'display_name');

        return is_string($name) ? $name : ($this->pendingPluginName ?? '');
    }

    /** Android-style install sheet: what it does, the permissions it wants, and a trust notice. */
    private function installModalBody(): HtmlString
    {
        $plugin = collect($this->available)->firstWhere('name', $this->pendingPluginName ?? '');
        $permissions = is_array($plugin) && is_array($plugin['permissions'] ?? null) ? $plugin['permissions'] : [];
        $official = is_array($plugin) && ($plugin['official'] ?? false) === true;
        $verified = is_array($plugin) && ($plugin['verified'] ?? false) === true;

        $html = '<p class="text-sm text-gray-600 dark:text-gray-300">This plugin will be downloaded from the marketplace, then enabled on your site.</p>';

        // Licence-delivered: the install claims a zero-cost licence into the
        // connected Magna Account first, so say so before the click.
        if (is_array($plugin) && ($plugin['claimable'] ?? false) === true) {
            $html .= '<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">A free licence is added to your connected Magna Account, which delivers the download.</p>';
        }

        $html .= '<div class="mt-4"><p class="text-sm font-semibold text-gray-900 dark:text-white mb-1.5">Permissions requested</p>';
        if ($permissions !== []) {
            $items = '';
            foreach ($permissions as $permission) {
                if (! is_string($permission)) {
                    continue;
                }

                $items .= '<li class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">'
                    .'<svg class="w-4 h-4 text-primary-500 shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd"/></svg>'
                    .'<code class="font-mono">'.e($permission).'</code></li>';
            }
            $html .= '<ul class="space-y-1.5">'.$items.'</ul>';
        } else {
            $html .= '<p class="text-sm text-gray-500 dark:text-gray-400">No special permissions requested.</p>';
        }
        $html .= '</div>';

        // The trust notice matches what the marketplace actually asserts about
        // the publisher. Official = the registry itself vouches for the
        // developer account (badge granted by the operator, never inferred
        // from the vendor prefix) — warning it against itself just teaches
        // admins to ignore the real warning. Everything else keeps the full
        // third-party caution, with the "identity checked" nuance for
        // verified publishers.
        if ($official) {
            $html .= <<<'HTML'
                <div class="mt-4 rounded-lg border border-success-300 dark:border-success-700 bg-success-50 dark:bg-success-950/30 px-4 py-3 flex gap-3">
                    <svg class="w-5 h-5 text-success-500 dark:text-success-400 shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M16.403 12.652a3 3 0 000-5.304 3 3 0 00-3.75-3.751 3 3 0 00-5.305 0 3 3 0 00-3.751 3.75 3 3 0 000 5.305 3 3 0 003.75 3.751 3 3 0 005.305 0 3 3 0 003.751-3.75zm-2.546-4.46a.75.75 0 00-1.214-.883l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd"/>
                    </svg>
                    <div class="text-sm text-success-800 dark:text-success-200">
                        <p class="font-semibold mb-0.5">Official plugin</p>
                        <p class="text-success-700 dark:text-success-300">Published by the marketplace's own team. Like every plugin it runs with full application access.</p>
                    </div>
                </div>
            HTML;

            return new HtmlString($html);
        }

        $heading = $verified ? 'Third-party plugin — verified publisher' : 'Third-party plugin';

        $html .= <<<HTML
            <div class="mt-4 rounded-lg border border-warning-300 dark:border-warning-700 bg-warning-50 dark:bg-warning-950/30 px-4 py-3 flex gap-3">
                <svg class="w-5 h-5 text-warning-500 dark:text-warning-400 shrink-0 mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/>
                </svg>
                <div class="text-sm text-warning-800 dark:text-warning-200">
                    <p class="font-semibold mb-0.5">{$heading}</p>
                    <p class="text-warning-700 dark:text-warning-300">Once enabled it runs with <strong>full application access</strong> — it can read your database, files, and environment. Only install plugins you trust.</p>
                </div>
            </div>
        HTML;

        return new HtmlString($html);
    }

    public function uninstallAction(): Action
    {
        return Action::make('uninstall')
            ->requiresConfirmation()
            ->modalHeading('Uninstall plugin')
            ->modalDescription('The plugin files are deleted from this site and its Composer entry removed. Database tables and their data are preserved — reinstalling the plugin picks them up again.')
            ->modalSubmitActionLabel('Uninstall')
            ->color('danger')
            ->action(function (): void {
                try {
                    $this->pluginManager()->uninstall($this->pendingPluginName ?? '', removeFiles: true);
                    Notification::make()->title('Plugin uninstalled.')->success()->send();
                    $url = static::getUrl();
                    $this->replaceUrl($url, 400);
                } catch (PluginNotFoundException) {
                    // The record is already gone — typically a failed install
                    // that rolled itself back while this page still showed the
                    // row. The outcome the admin wanted is already true; the
                    // "run composer require" wording would only mislead here.
                    Notification::make()->title('Plugin already removed — refreshing the list.')->success()->send();
                    $this->refreshPlugins();
                } catch (Throwable $e) {
                    Notification::make()->title('Uninstall failed')->body($e->getMessage())->danger()->send();
                } finally {
                    $this->pendingPluginName = null;
                }
            });
    }

    public function purgeAction(): Action
    {
        return Action::make('purge')
            ->requiresConfirmation()
            ->modalHeading('Purge plugin data')
            ->modalDescription('Deletes the plugin files AND drops every database table it created, with all their data. This cannot be undone.')
            ->modalSubmitActionLabel('Delete everything')
            ->color('danger')
            ->action(function (): void {
                try {
                    $this->pluginManager()->uninstall($this->pendingPluginName ?? '', purge: true, removeFiles: true);
                    Notification::make()->title('Plugin purged.')->success()->send();
                    $url = static::getUrl();
                    $this->replaceUrl($url, 400);
                } catch (PluginNotFoundException) {
                    // See uninstallAction(): the row was stale, nothing to purge.
                    Notification::make()->title('Plugin already removed — refreshing the list.')->success()->send();
                    $this->refreshPlugins();
                } catch (Throwable $e) {
                    Notification::make()->title('Purge failed')->body($e->getMessage())->danger()->send();
                } finally {
                    $this->pendingPluginName = null;
                }
            });
    }

    // ── Data refresh ──────────────────────────────────────────────────────────

    public function refreshPlugins(): void
    {
        // All the merge rules (records × discovery × update checks × the
        // marketplace catalog) live in PluginCatalogView; the page only
        // holds the snapshot. The old inline version resolved PluginManager
        // three times and — via a closure that forgot to import
        // $licenseBlocked — silently never rendered the renew prompt.
        $snapshot = app(PluginCatalogView::class)->build();

        $this->installed = $snapshot->installed;
        $this->available = $snapshot->available;
        $this->marketplaceUnreachable = $snapshot->marketplaceUnreachable;
    }

    /**
     * Drop the cached catalog, ask the marketplace again, and check for
     * updates. The catalog is cached for an hour (a plugin published minutes
     * ago is absent until the TTL lapses), and the "Update now" banners read
     * update_checks rows that only a check-in writes — on its 12-hour
     * schedule. This button is how an admin says "ask again now" for both.
     */
    public function refreshCatalog(MarketplaceClient $marketplace, UpdateCheckClient $updates): void
    {
        $marketplace->clearCache();
        $this->refreshPlugins();

        // A dead network or a throttled manager degrades to a catalog-only
        // refresh with a warning — never a broken page.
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

        $updatesFound = UpdateCheck::pluginsWithUpdates()->count();

        Notification::make()
            ->title('Catalog refreshed — '.count($this->available).' available to install.')
            ->body(match (true) {
                $updatesFound === 1 => 'One installed plugin has an update.',
                $updatesFound > 1 => $updatesFound.' installed plugins have updates.',
                default => 'All installed plugins are up to date.',
            })
            ->success()
            ->send();
    }

    // ── Internal helpers ──────────────────────────────────────────────────────

    /**
     * The installed rows after the status filter and search — one filter for
     * the table, the bulk-action name list and the select-all state, which
     * previously each carried their own copy.
     *
     * @return list<array<string, mixed>>
     */
    private function filteredInstalled(): array
    {
        $search = strtolower(trim($this->searchInstalled));

        return array_values(array_filter(
            $this->installed,
            function (array $p) use ($search): bool {
                $statusOk = match ($this->statusFilter) {
                    'active' => (bool) $p['enabled'],
                    'inactive' => ! (bool) $p['enabled'],
                    'update' => $p['update_version'] !== null,
                    default => true,
                };

                if (! $statusOk || $search === '') {
                    return $statusOk;
                }

                return $this->matchesSearch($p, $search);
            },
        ));
    }

    /**
     * Case-insensitive search over the fields both plugin lists show.
     *
     * @param  array<string, mixed>  $plugin
     */
    private function matchesSearch(array $plugin, string $query): bool
    {
        foreach (['display_name', 'description', 'author'] as $key) {
            $value = $plugin[$key] ?? null;

            if (is_string($value) && str_contains(strtolower($value), $query)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the names of plugins currently visible in the filtered installed table.
     *
     * @return list<string>
     */
    private function currentFilteredNames(): array
    {
        $names = [];

        foreach ($this->filteredInstalled() as $plugin) {
            if (is_string($plugin['name'] ?? null)) {
                $names[] = $plugin['name'];
            }
        }

        return $names;
    }

    /**
     * One resolution point for the lifecycle manager — a Livewire page has no
     * constructor injection for actions, and each inline app() call counts
     * against the app() ratchet.
     */
    private function pluginManager(): PluginManager
    {
        return app(PluginManager::class);
    }
}
