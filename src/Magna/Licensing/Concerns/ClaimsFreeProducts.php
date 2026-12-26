<?php

declare(strict_types=1);

namespace Magna\Licensing\Concerns;

use Filament\Notifications\Notification;
use Magna\Licensing\LicenseClient;
use Magna\Licensing\LicenseInstaller;
use Magna\Marketplace\MarketplaceClient;
use Throwable;

/**
 * One-click install of a free licence-delivered product from a catalog page:
 * claim its zero-cost licence into the connected Magna Account, then install
 * it through the same signed archive pipe a purchase uses.
 *
 * Shared by the Themes page (free themes) and the Plugins page (free
 * hosted-zip plugins) because the sequence is identical and the risky part —
 * which licence id actually gets installed — must not drift between them.
 *
 * The consuming page must also use ChecksOutWithRazorpay, which supplies
 * requireConnectedAccount() and walletLicenseIdFor().
 */
trait ClaimsFreeProducts
{
    /**
     * Claim and install, telling the admin about every outcome except full
     * success — the caller owns the success notification, because what comes
     * after an install differs per product (a theme offers activation and
     * demo content; a plugin is simply running).
     *
     * @param  string  $noun  'theme' or 'plugin', for the failure copy
     * @param  string  $because  why connecting an account is required, shown when none is
     * @return string|null the installer's success message, or null when
     *                     anything short of an install happened (already
     *                     notified here)
     */
    protected function claimAndInstall(
        string $package,
        string $noun,
        string $because,
        LicenseClient $client,
        LicenseInstaller $installer,
        MarketplaceClient $marketplace,
    ): ?string {
        if (! $this->requireConnectedAccount($because)) {
            return null;
        }

        $result = $client->claimFree($package);

        if ($result['ok'] !== true) {
            Notification::make()
                ->title('Could not get this '.$noun)
                ->body(is_string($result['message'] ?? null) ? $result['message'] : 'The marketplace refused this request.')
                ->danger()
                ->send();

            return null;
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
                ->body('Install it from the Magna Account page.')
                ->success()
                ->send();

            return null;
        }

        try {
            $message = $installer->installLicense($licenseId, $package);
        } catch (Throwable $e) {
            Notification::make()
                ->title('Added to your account — but the install did not finish')
                ->body($e->getMessage().' Install it from the Magna Account page.')
                ->warning()
                ->send();

            return null;
        }

        $marketplace->clearCache();

        return $message;
    }
}
