<?php

declare(strict_types=1);

namespace Magna\Themes;

use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Serves a whitelisted static file from an installed theme. */
class ThemeAssetController extends Controller
{
    public function show(ThemeAssets $assets, string $vendor, string $theme, string $path): BinaryFileResponse
    {
        $file = $assets->resolve($vendor, $theme, $path);

        if ($file === null) {
            abort(404);
        }

        return response()->file($file, [
            'Content-Type' => (string) $assets->contentType($path),
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
