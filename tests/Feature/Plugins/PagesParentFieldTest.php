<?php

declare(strict_types=1);

/**
 * The entry form's Parent picker: nesting a page from the panel, with no
 * shell. Saving rebuilds the URL path (HierarchyMaintainer) and the old URL
 * answers 301 (the pages plugin's rename listener); the picker never offers
 * the page itself or anything below it.
 */

use Filament\Facades\Filament;
use Livewire\Livewire;
use Magna\Admin\Resources\Entry\EditEntry;
use Magna\Admin\Resources\Entry\ParentEntryField;
use Magna\Auth\Role;
use Magna\Content\Entry;
use Magna\Content\EntryManager;
use Magna\Content\SchemaRegistry;
use Magna\Plugins\PluginManager;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;

uses(PluginTestCase::class);

beforeEach(function (): void {
    skipWithoutDevPlugin('magna-cms/pages');
    app(PluginManager::class)->enable('magna-cms/pages');
    Filament::setCurrentPanel(Filament::getPanel('magna'));

    $role = Role::factory()->create(['is_super_admin' => true]);
    $admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $admin->assignRole($role);
    test()->actingAs($admin);
});

function parentFieldPage(string $title, string $slug, ?string $parentId = null): Entry
{
    $manager = app(EntryManager::class);

    $entry = $manager->create('page', ['title' => $title, 'slug' => $slug, 'parent_id' => $parentId, 'blocks_data' => []]);

    return $manager->publish($entry);
}

it('nests a page under the chosen parent, rebuilds its path, and 301s the old URL', function (): void {
    $caseStudies = parentFieldPage('Case studies', 'case-studies');
    $acme = parentFieldPage('Acme', 'acme');

    Livewire::withQueryParams(['type' => 'page'])
        ->test(EditEntry::class, ['record' => $acme->id])
        ->assertSee('Parent')
        ->fillForm(['parent_id' => (string) $caseStudies->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    $acme = Entry::type('page')->findOrFail($acme->getKey());
    expect($acme->parent_id)->toBe((string) $caseStudies->getKey())
        ->and($acme->path)->toBe('case-studies/acme');

    $this->get('/acme')->assertStatus(301)->assertHeader('Location', url('/case-studies/acme'));
});

it('moves a nested page back to the top level when the parent is cleared', function (): void {
    $parent = parentFieldPage('Case studies', 'case-studies');
    $child = parentFieldPage('Acme', 'acme', (string) $parent->getKey());

    Livewire::withQueryParams(['type' => 'page'])
        ->test(EditEntry::class, ['record' => $child->id])
        ->assertSet('data.parent_id', (string) $parent->getKey())
        ->fillForm(['parent_id' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Entry::type('page')->findOrFail($child->getKey())->path)->toBe('acme');
});

it('never offers the page itself or its descendants as a parent', function (): void {
    $top = parentFieldPage('Top', 'top');
    $middle = parentFieldPage('Middle', 'middle', (string) $top->getKey());
    $leaf = parentFieldPage('Leaf', 'leaf', (string) $middle->getKey());
    $other = parentFieldPage('Other', 'other');

    $type = app(SchemaRegistry::class)->get('page');
    $options = ParentEntryField::options($type, $top);

    expect(array_keys($options))->toBe([(string) $other->getKey()])
        ->and(array_keys(ParentEntryField::options($type, $leaf)))
        ->toContain((string) $top->getKey(), (string) $middle->getKey(), (string) $other->getKey())
        ->and($options[(string) $other->getKey()])->toBe('Other (/other)');
});

it('refuses a cycle submitted past the picker and keeps the tree intact', function (): void {
    $top = parentFieldPage('Top', 'top');
    $child = parentFieldPage('Child', 'child', (string) $top->getKey());

    Livewire::withQueryParams(['type' => 'page'])
        ->test(EditEntry::class, ['record' => $top->id])
        ->fillForm(['parent_id' => (string) $child->getKey()])
        ->call('save');

    expect(Entry::type('page')->findOrFail($top->getKey())->parent_id)->toBeNull()
        ->and(Entry::type('page')->findOrFail($child->getKey())->path)->toBe('top/child');
});
