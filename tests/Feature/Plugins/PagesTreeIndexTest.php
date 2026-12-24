<?php

declare(strict_types=1);

/**
 * The Pages screen's tree: pages listed under their parents, and moved —
 * by drag (movePage) or the "Move under…" bar — without a shell. Moving a
 * page rebuilds its path and 301s the old URL; a move into its own subtree
 * is refused with a notice, not an error page.
 */

use Filament\Facades\Filament;
use Livewire\Livewire;
use Magna\Auth\Role;
use Magna\Content\Entry;
use Magna\Content\EntryManager;
use Magna\Pages\Filament\Pages\PagesIndexPage;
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

function treeIndexPage(string $title, string $slug, ?string $parentId = null): Entry
{
    $manager = app(EntryManager::class);

    return $manager->publish($manager->create('page', ['title' => $title, 'slug' => $slug, 'parent_id' => $parentId, 'blocks_data' => []]));
}

it('lists pages as a tree, each child after its parent', function (): void {
    $work = treeIndexPage('Work', 'work');
    treeIndexPage('Acme', 'acme', (string) $work->getKey());
    treeIndexPage('About', 'about');

    Livewire::test(PagesIndexPage::class)
        ->assertSeeInOrder(['About', 'Work', 'Acme'])
        ->assertSee('Drag a page onto another to nest it');
});

it('nests a dropped page under its target and 301s the old URL', function (): void {
    $caseStudies = treeIndexPage('Case studies', 'case-studies');
    $acme = treeIndexPage('Acme', 'acme');

    Livewire::test(PagesIndexPage::class)
        ->call('movePage', (string) $acme->getKey(), (string) $caseStudies->getKey())
        ->assertNotified();

    expect(Entry::type('page')->findOrFail($acme->getKey())->path)->toBe('case-studies/acme');
    $this->get('/acme')->assertStatus(301)->assertHeader('Location', url('/case-studies/acme'));
});

it('moves a page with the Move bar, including back to the top level', function (): void {
    $parent = treeIndexPage('Case studies', 'case-studies');
    $child = treeIndexPage('Acme', 'acme', (string) $parent->getKey());

    Livewire::test(PagesIndexPage::class)
        ->call('startMove', (string) $child->getKey())
        ->assertSet('moveTargetId', (string) $parent->getKey())
        ->assertSee('Move under')
        ->set('moveTargetId', '')
        ->call('confirmMove')
        ->assertSet('movingPageId', null);

    expect(Entry::type('page')->findOrFail($child->getKey())->path)->toBe('acme');
});

it('offers only pages outside the moving subtree as targets', function (): void {
    $top = treeIndexPage('Top', 'top');
    $middle = treeIndexPage('Middle', 'middle', (string) $top->getKey());
    treeIndexPage('Other', 'other');

    Livewire::test(PagesIndexPage::class)
        ->call('startMove', (string) $top->getKey())
        ->assertViewHas('moveOptions', fn (array $options): bool => array_values($options) === ['Other (/other)']
            && ! array_key_exists((string) $middle->getKey(), $options));
});

it('refuses a drop into the page\'s own subtree with a notice', function (): void {
    $top = treeIndexPage('Top', 'top');
    $child = treeIndexPage('Child', 'child', (string) $top->getKey());

    Livewire::test(PagesIndexPage::class)
        ->call('movePage', (string) $top->getKey(), (string) $child->getKey())
        ->assertNotified('Could not move the page');

    expect(Entry::type('page')->findOrFail($top->getKey())->parent_id)->toBeNull()
        ->and(Entry::type('page')->findOrFail($child->getKey())->path)->toBe('top/child');
});

it('refuses a move from someone who cannot edit pages', function (): void {
    $page = treeIndexPage('Acme', 'acme');
    $parent = treeIndexPage('Work', 'work');

    $role = Role::factory()->create();
    $role->grant('panel.access', 'pages.content');
    $editor = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $editor->assignRole($role);

    Livewire::actingAs($editor)
        ->test(PagesIndexPage::class)
        ->call('movePage', (string) $page->getKey(), (string) $parent->getKey())
        ->assertForbidden();

    expect(Entry::type('page')->findOrFail($page->getKey())->path)->toBe('acme');
});
