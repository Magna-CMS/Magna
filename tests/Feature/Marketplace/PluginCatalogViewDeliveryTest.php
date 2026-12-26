<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Magna\Marketplace\Marketplace;
use Magna\Marketplace\PluginCatalogView;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * The snapshot's available rows carry the delivery channel. The page's
 * Install button decides between the licence pipe and Composer from these
 * two fields — dropping them here is how magna/defence ended up in
 * `composer require` in the first place.
 */
it('carries claimable and distribution through to the available rows', function (): void {
    Cache::flush();
    Http::fake([Marketplace::API_BASE.'/*' => Http::response([
        [
            'package' => 'acme/defence',
            'name' => 'Acme Defence',
            'version' => '1.0.0',
            'compat' => '^1.0',
            'pricingModel' => 'free',
            'distribution' => 'hosted_zip',
            'claimable' => true,
        ],
        [
            'package' => 'acme/forum',
            'name' => 'Acme Forum',
            'version' => '1.2.0',
            'compat' => '^1.0',
        ],
    ])]);

    $rows = collect(app(PluginCatalogView::class)->build()->available)->keyBy('name');

    expect($rows['acme/defence']['claimable'])->toBeTrue()
        ->and($rows['acme/defence']['distribution'])->toBe('hosted_zip')
        // An old marketplace's row reads as an ordinary Composer plugin.
        ->and($rows['acme/forum']['claimable'])->toBeFalse()
        ->and($rows['acme/forum']['distribution'])->toBe('composer');
});
