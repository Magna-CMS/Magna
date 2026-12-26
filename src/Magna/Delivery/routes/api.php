<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Magna\Auth\Http\Middleware\DenyManagementCrossOriginMiddleware;
use Magna\Delivery\Controllers\ContentListController;
use Magna\Delivery\Controllers\ContentSingleController;
use Magna\Delivery\Controllers\OpenApiController;
use Magna\Delivery\Controllers\PreviewTokenController;

/*
|--------------------------------------------------------------------------
| Magna Delivery — REST API routes
|--------------------------------------------------------------------------
| Prefix: /api/v1  (set in DeliveryServiceProvider)
| Delivery endpoints (GET /content/{type}, /content/{type}/{id}): a delivery-scope
| token is required. Management tokens are rejected with 403 by MagnaApiMiddleware.
| Management-only endpoints (e.g. preview tokens): management token required.
*/

// Health probe — no auth required; used by load balancers and Octane smoke tests.
Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('magna.delivery.health');

Route::middleware('magna.api:delivery')->group(function (): void {
    Route::get('/content/{type}', ContentListController::class)->name('magna.delivery.list');
    Route::get('/content/{type}/{id}', ContentSingleController::class)->name('magna.delivery.single');
});

Route::middleware(['magna.api:management', DenyManagementCrossOriginMiddleware::class])->group(function (): void {
    Route::post('/content/{type}/{id}/preview-token', PreviewTokenController::class)->name('magna.delivery.preview-token');
    Route::get('/openapi.json', OpenApiController::class)->name('magna.delivery.openapi');
});
