<?php

declare(strict_types=1);

namespace Magna\Admin\Resources\Entry;

use Closure;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Support\Facades\Log;
use Magna\Contracts\ExtendsEntryTable;
use Throwable;

/**
 * What enabled plugins implementing ExtendsEntryTable add to one content
 * type's entry list.
 *
 * The contract promises Filament columns and filters but cannot type them;
 * anything else would break the whole list, so it is dropped rather than
 * trusted. A plugin that throws while being asked is logged and skipped: the
 * list is how editors reach their content, so one bad plugin costs only its
 * own additions.
 */
class EntryTableExtensions
{
    /** @param  list<ExtendsEntryTable>  $plugins */
    public function __construct(
        private readonly array $plugins,
        private readonly string $contentType,
    ) {}

    /** @return list<Column> */
    public function columns(): array
    {
        return $this->collect(
            Column::class,
            fn (ExtendsEntryTable $plugin): array => $plugin->entryTableColumns($this->contentType),
        );
    }

    /** @return list<BaseFilter> */
    public function filters(): array
    {
        return $this->collect(
            BaseFilter::class,
            fn (ExtendsEntryTable $plugin): array => $plugin->entryTableFilters($this->contentType),
        );
    }

    /**
     * @template TExtension of object
     *
     * @param  class-string<TExtension>  $expected
     * @param  Closure(ExtendsEntryTable): array<int, mixed>  $contributions
     * @return list<TExtension>
     */
    private function collect(string $expected, Closure $contributions): array
    {
        // No type on screen means no list to extend.
        if ($this->contentType === '') {
            return [];
        }

        $extensions = [];

        foreach ($this->plugins as $plugin) {
            try {
                foreach ($contributions($plugin) as $extension) {
                    if ($extension instanceof $expected) {
                        $extensions[] = $extension;
                    }
                }
            } catch (Throwable $e) {
                Log::error('Plugin ['.$plugin::class."] skipped on the [{$this->contentType}] entry list: {$e->getMessage()}");
            }
        }

        return $extensions;
    }
}
