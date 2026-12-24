<?php

declare(strict_types=1);

namespace Magna\Admin\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Magna\Marketplace\MarketplaceClient;
use Magna\Marketplace\PluginInstallStarter;
use Magna\Plugins\PluginRecord;

/**
 * The Themes page's first-run gate: themes render pages and site kits through
 * Magna Pages, so a site without it is shown how to get it before a theme list
 * it could not use.
 *
 * The install is the Plugins page's own: PluginInstallStarter queues it, and
 * TracksPluginInstalls polls it and runs it inline when no worker takes the
 * job. Its reload on completion is what swaps the gate for the themes.
 */
trait RequiresMagnaPages
{
    use TracksPluginInstalls;

    /** The manifest name, not the plugins-dev directory (magna/pages). */
    public const PAGES_PACKAGE = 'magna-cms/pages';

    /** 'enabled', 'disabled' (installed, switched off) or 'missing'. */
    #[Locked]
    public string $pagesState = 'enabled';

    /** Whether the marketplace answered with a Magna Pages listing. */
    #[Locked]
    public bool $pagesListed = false;

    /** Livewire mount hook, with the marketplace client method-injected. */
    public function mountRequiresMagnaPages(MarketplaceClient $marketplace): void
    {
        $enabled = PluginRecord::query()->where('name', self::PAGES_PACKAGE)->value('enabled');

        $this->pagesState = match ($enabled) {
            null => 'missing',
            true, 1, '1' => 'enabled',
            default => 'disabled',
        };

        if ($this->pagesState === 'missing') {
            $this->pagesListed = $marketplace->plugin(self::PAGES_PACKAGE) !== null;
        }
    }

    /** Whether the install is under way — the gate shows progress instead of the button. */
    public function pagesInstalling(): bool
    {
        return in_array(self::PAGES_PACKAGE, $this->installQueue, true);
    }

    /** @return array<string, array{state: string|null, message: string, details: string|null, waiting_seconds: int, kind: string}> */
    public function pagesInstallProgress(): array
    {
        return $this->installProgress();
    }

    public function installPagesAction(): Action
    {
        return Action::make('installPages')
            ->label('Install Magna Pages')
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize(fn (): bool => Gate::allows('plugins.manage'))
            ->disabled(fn (): bool => ! $this->pagesListed || $this->pagesInstalling())
            ->action(function (PluginInstallStarter $starter): void {
                Gate::authorize('plugins.manage');

                if ($this->pagesState !== 'missing' || ! $starter->start(self::PAGES_PACKAGE)) {
                    return;
                }

                $this->trackInstall(self::PAGES_PACKAGE);

                Notification::make()
                    ->title('Installing Magna Pages…')
                    ->body('Keep this page open — themes appear here once it is installed and enabled.')
                    ->send();
            });
    }
}
