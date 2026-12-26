<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Magna\Themes\ThemeAssets;

if (! function_exists('magna_theme_asset')) {
    /** Versioned URL of a file in the active theme (see ThemeAssets). */
    function magna_theme_asset(string $path): string
    {
        return Container::getInstance()->make(ThemeAssets::class)->urlForActive($path);
    }
}
