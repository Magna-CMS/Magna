<?php

declare(strict_types=1);

namespace Magna\Settings\Exceptions;

use LogicException;
use Magna\Settings\Settings;

/**
 * save() was called on an object built with `new` or the container while the
 * group already has saved values. Nothing was written.
 */
final class SettingsNotLoadedException extends LogicException
{
    public static function for(Settings $settings): self
    {
        return new self(sprintf(
            'Refusing to save %1$s: it was never loaded, so it holds class defaults that would overwrite the saved [%2$s] settings. Start from %1$s::get() instead of `new` or the container.',
            $settings::class,
            $settings::group(),
        ));
    }
}
