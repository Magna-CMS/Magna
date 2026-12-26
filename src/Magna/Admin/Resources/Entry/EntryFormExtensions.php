<?php

declare(strict_types=1);

namespace Magna\Admin\Resources\Entry;

use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\Log;
use Magna\Contracts\ExtendsEntryForm;
use Throwable;

/**
 * What enabled plugins implementing ExtendsEntryForm add to one content type's
 * entry form.
 *
 * The contract promises Filament components but cannot type them; anything else
 * would break the whole form, so it is dropped rather than trusted. A plugin
 * that throws while being asked is logged and skipped: the form is how editors
 * write their content, so one bad plugin costs only its own fields.
 */
class EntryFormExtensions
{
    /** @param  list<ExtendsEntryForm>  $plugins */
    public function __construct(
        private readonly array $plugins,
        private readonly string $contentType,
    ) {}

    /** @return list<Component> */
    public function components(): array
    {
        $components = [];

        foreach ($this->plugins as $plugin) {
            try {
                foreach ($plugin->entryFormExtensions($this->contentType) as $component) {
                    if ($component instanceof Component) {
                        $components[] = $component;
                    }
                }
            } catch (Throwable $e) {
                Log::error('Plugin ['.$plugin::class."] skipped on the [{$this->contentType}] entry form: {$e->getMessage()}");
            }
        }

        return $components;
    }
}
