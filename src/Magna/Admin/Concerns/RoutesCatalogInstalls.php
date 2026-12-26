<?php

declare(strict_types=1);

namespace Magna\Admin\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Magna\Admin\Pages\AccountCentrePage;
use Magna\Licensing\LicenseClient;
use Magna\Licensing\LicenseInstaller;
use Magna\Marketplace\MarketplaceClient;

/**
 * The Plugins page's install routing: which delivery channel an Install
 * click takes, decided from the catalog row's own delivery fields.
 *
 * `composer require` only works for a plugin the public registry carries.
 * Everything else — a claimable free archive, a licence-gated product, a
 * hub-hosted zip with nothing claimable yet — used to fall through to
 * Composer anyway and die in "could not be found in any version"
 * (magna/defence, in production). Each of those now gets its own ending.
 *
 * The consuming page must also use ClaimsFreeProducts (and, through it,
 * ChecksOutWithRazorpay) and expose $available and refreshPlugins().
 */
trait RoutesCatalogInstalls
{
    /**
     * Route an Install click by delivery channel. True when this handled it
     * — installed through the licence pipe, or refused with the real reason
     * — false when the package is Composer's to install.
     */
    protected function startLicensedInstall(string $package, LicenseClient $licenses, LicenseInstaller $installer, MarketplaceClient $marketplace): bool
    {
        // A claimable plugin is a free hub-hosted archive: claim its
        // zero-cost licence into the connected Magna Account and install
        // through the signed archive pipe — one click, same as a free theme.
        if ($this->availableField($package, 'claimable') === true) {
            $this->installClaimedPlugin($package, $licenses, $installer, $marketplace);

            return true;
        }

        // Licence-gated but not claimable and not priced on this page — the
        // licence is bought elsewhere or issued by hand. Point at the wallet
        // instead of letting Composer fail on a package it cannot see.
        if ($this->availableField($package, 'license_required') === true) {
            Notification::make()
                ->title("{$package} needs a licence")
                ->body('Once your Magna Account holds its licence, install it from the Magna Account page.')
                ->warning()
                ->actions([
                    Action::make('account')->label('Open Magna Account')->url(AccountCentrePage::getUrl()),
                ])
                ->send();

            return true;
        }

        // Hub-hosted but with nothing claimable right now (no approved
        // archive yet, or an older hub): refuse with the real reason.
        if ($this->availableField($package, 'distribution') === 'hosted_zip') {
            Notification::make()
                ->title("Can't install {$package} from here yet")
                ->body('This plugin is delivered by licence and has no claimable release right now. Check the Magna Account page, or ask the marketplace operator.')
                ->warning()
                ->send();

            return true;
        }

        return false;
    }

    /** One field of a catalog row, or null when the package is not listed. */
    protected function availableField(string $package, string $field): mixed
    {
        $plugin = collect($this->available)->firstWhere('name', $package);

        return is_array($plugin) ? ($plugin[$field] ?? null) : null;
    }

    /**
     * The claim-and-install sequence (ClaimsFreeProducts), with this page's
     * endings: a fresh snapshot so the plugin moves to Installed, and the
     * soft reload every other successful action here finishes with.
     */
    private function installClaimedPlugin(string $package, LicenseClient $licenses, LicenseInstaller $installer, MarketplaceClient $marketplace): void
    {
        $message = $this->claimAndInstall(
            $package,
            'plugin',
            'This plugin is delivered by licence — connect your Magna Account to install it.',
            $licenses,
            $installer,
            $marketplace,
        );

        if ($message === null) {
            return;
        }

        $this->refreshPlugins();

        Notification::make()->title($message)->success()->send();

        $this->replaceUrl(static::getUrl(), 800);
    }
}
