<?php

declare(strict_types=1);

namespace Magna\Admin\Resources\Entry;

use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Model;
use Magna\Content\ContentType;
use Magna\Content\Entry;

/**
 * The "Parent" picker on the entry form of a hierarchical content type —
 * the panel's way to nest a page, which until now took a shell one-liner.
 *
 * The field only offers parents a save could accept: never the entry itself,
 * never one of its descendants (a cycle), never a working draft copy, and
 * only entries in the same locale. HierarchyMaintainer remains the backstop
 * that rejects a cycle or a URL collision whatever the caller; this keeps the
 * form from offering a choice that would only be refused.
 */
final class ParentEntryField
{
    public static function for(ContentType $type): ?Select
    {
        if (! $type->hierarchical) {
            return null;
        }

        return Select::make('parent_id')
            ->label('Parent')
            ->placeholder('None (top level)')
            ->helperText('Nests this entry under another: its URL becomes the parent\'s URL followed by its own slug, and the old URL redirects.')
            ->options(fn (?Model $record): array => self::options($type, $record instanceof Entry ? $record : null))
            ->searchable()
            ->nullable();
    }

    /**
     * Selectable parents, keyed by id, labelled with an indented title and
     * the entry's URL path, in tree order.
     *
     * @return array<string, string>
     */
    public static function options(ContentType $type, ?Entry $current): array
    {
        $query = Entry::type($type->handle)->whereNull('draft_of');

        if ($current !== null) {
            $query->where('locale', $current->locale ?? '');
        }

        /** @var list<Entry> $candidates */
        $candidates = $query->get()->all();

        $parents = [];
        foreach ($candidates as $candidate) {
            $parents[self::idOf($candidate)] = $candidate->parent_id;
        }

        $excluded = $current !== null ? self::idOf($current) : null;

        $rows = [];
        foreach ($candidates as $candidate) {
            $id = self::idOf($candidate);
            if ($excluded !== null && self::isSelfOrDescendant($id, $excluded, $parents)) {
                continue;
            }

            $slug = $candidate->getAttribute('slug');
            $path = $candidate->path ?? (is_string($slug) ? $slug : '');
            $rows[] = ['id' => $id, 'path' => $path, 'label' => self::label($candidate, $path)];
        }

        // "/" sorted below every slug character, so a parent's children
        // follow it directly instead of after its hyphenated siblings.
        usort($rows, fn (array $a, array $b): int => strcmp(
            str_replace('/', "\x01", $a['path']),
            str_replace('/', "\x01", $b['path']),
        ));

        $options = [];
        foreach ($rows as $row) {
            $options[$row['id']] = $row['label'];
        }

        return $options;
    }

    /**
     * Whether $id is $excluded or sits anywhere below it.
     *
     * @param  array<string, string|null>  $parents  id => parent id
     */
    private static function isSelfOrDescendant(string $id, string $excluded, array $parents): bool
    {
        $cursor = $id;
        // Bounded by the number of entries: a corrupt cyclic chain ends.
        for ($steps = 0; $steps <= count($parents); $steps++) {
            if ($cursor === $excluded) {
                return true;
            }

            $next = $parents[$cursor] ?? null;
            if ($next === null || $next === '') {
                return false;
            }
            $cursor = $next;
        }

        return false;
    }

    private static function idOf(Entry $entry): string
    {
        $key = $entry->getKey();

        return is_scalar($key) ? (string) $key : '';
    }

    private static function label(Entry $entry, string $path): string
    {
        $title = $entry->getAttribute('title') ?? $entry->getAttribute('name') ?? $entry->getAttribute('slug');
        $title = is_scalar($title) && (string) $title !== '' ? (string) $title : 'Untitled';

        $depth = $path === '' ? 0 : substr_count($path, '/');

        return str_repeat('— ', $depth).$title.' (/'.$path.')';
    }
}
