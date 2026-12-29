<?php

declare(strict_types=1);

/**
 * A page's own settings must be VISIBLE and must TRAVEL.
 *
 * PagesPageSettingsTest covers the feature working as designed; this file
 * covers the two ways it was invisible. The Lekha FAQ page carried a stale
 * `{"style":{"background":"#585555"}}` from an old builder experiment: it
 * repainted the body behind every band, and nothing in the pages list, the
 * entry view, or an export said it existed — the override was found by
 * querying the database. Two fixes, both regression-tested here: the pages
 * list badges a non-empty override (naming its groups), and the site-kit
 * carries `page_settings` so export, diff, and sync see it like any other
 * page field.
 */

use Livewire\Livewire;
use Magna\Auth\Role;
use Magna\Content\Entry;
use Magna\Content\EntryManager;
use Magna\Pages\Filament\Pages\PagesIndexPage;
use Magna\Pages\SiteKit\SiteKit;
use Magna\Plugins\PluginManager;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;

uses(PluginTestCase::class);

function pageSettingsEditor(): User
{
    skipWithoutDevPlugin('magna-cms/pages');
    app(PluginManager::class)->enable('magna-cms/pages');

    $user = User::factory()->create();
    $role = Role::factory()->create();
    $role->grant('panel.access', 'pages.content', 'pages.design', 'pages.publish');
    $user->assignRole($role);

    return $user;
}

/** @param array<string, mixed>|null $settings */
function pageWithSettings(User $author, string $title, string $slug, ?array $settings): Entry
{
    $entry = app(EntryManager::class)->create('page', [
        'title' => $title, 'slug' => $slug, 'blocks_data' => [],
    ], $author->id);

    if ($settings !== null) {
        // The builder's settings endpoint writes the attribute directly
        // (BuilderApiController::settings) — mirror that write path.
        $entry->setAttribute('page_settings', $settings);
        $entry->save();
    }

    return $entry;
}

it('badges a page with a non-empty settings override, naming the groups', function (): void {
    $user = pageSettingsEditor();

    pageWithSettings($user, 'Styled', 'ps-styled', [
        'style' => [
            'background' => '#585555',
            'paddingTop' => ['$responsive' => ['tablet' => '2rem', 'mobile' => '1rem']],
        ],
    ]);
    pageWithSettings($user, 'Plain', 'ps-plain', null);

    Livewire::actingAs($user)
        ->test(PagesIndexPage::class)
        ->assertSee('style · style:tablet · style:mobile');
});

it('shows no badge for a page without an override, or with a cleared one', function (): void {
    $user = pageSettingsEditor();

    pageWithSettings($user, 'Plain', 'ps-plain', null);
    // Cleared in the builder: sanitize() of an emptied form stores [].
    pageWithSettings($user, 'Cleared', 'ps-cleared', []);

    Livewire::actingAs($user)
        ->test(PagesIndexPage::class)
        ->assertDontSee('overrides the theme');
});

it('badges a page-level chrome choice too', function (): void {
    $user = pageSettingsEditor();

    pageWithSettings($user, 'Own header', 'ps-own-header', ['header' => 'none']);

    // "header" alone appears all over this screen (the templates section,
    // the role picker) — the badge's tooltip is the distinctive marker.
    Livewire::actingAs($user)
        ->test(PagesIndexPage::class)
        ->assertSee('This page overrides the theme');
});

it('carries page_settings through an export, a wipe, and an apply', function (): void {
    $user = pageSettingsEditor();

    $override = ['style' => ['background' => '#585555']];
    pageWithSettings($user, 'FAQ', 'ps-faq', $override);

    $bundle = app(SiteKit::class)->build();

    // The export says the override exists — the whole point.
    expect(json_encode($bundle))->toContain('"background":"#585555"');

    Entry::type('page')->delete();

    app(SiteKit::class)->apply($bundle, $user->id);

    $restored = Entry::type('page')->where('slug', 'ps-faq')->firstOrFail();
    expect($restored->getAttribute('page_settings'))->toBe($override);
});

it('reports a drifted override in the diff, and settles after sync', function (): void {
    $user = pageSettingsEditor();

    $page = pageWithSettings($user, 'FAQ', 'ps-faq', ['style' => ['background' => '#585555']]);
    $bundle = app(SiteKit::class)->build();

    // Drift: the override changes locally after the export.
    $page->setAttribute('page_settings', ['style' => ['background' => '#ffffff']]);
    $page->save();

    $kit = app(SiteKit::class);
    expect($kit->diff($bundle)['pages']['changed'])->toContain('ps-faq@');

    $kit->apply($bundle, $user->id);

    expect(Entry::type('page')->where('slug', 'ps-faq')->firstOrFail()->getAttribute('page_settings'))
        ->toBe(['style' => ['background' => '#585555']])
        ->and($kit->diff($bundle)['pages']['changed'])->toBe([]);
});

it('leaves an existing override alone when the kit row predates the key', function (): void {
    $user = pageSettingsEditor();

    $override = ['style' => ['background' => '#585555']];
    pageWithSettings($user, 'FAQ', 'ps-faq', $override);

    $bundle = app(SiteKit::class)->build();

    // An older environment's kit: same page, no page_settings key at all.
    foreach ($bundle['pages'] as &$row) {
        unset($row['page_settings']);
    }
    unset($row);

    app(SiteKit::class)->apply($bundle, $user->id);

    // Partial update: an absent key is "no opinion", never a clear.
    expect(Entry::type('page')->where('slug', 'ps-faq')->firstOrFail()->getAttribute('page_settings'))
        ->toBe($override);
});

it('treats a cleared override and a never-set one as the same site in the diff', function (): void {
    $user = pageSettingsEditor();

    // Cleared locally: the builder stored [] after the override was removed.
    pageWithSettings($user, 'FAQ', 'ps-faq', []);

    $bundle = app(SiteKit::class)->build();

    // An old kit of the same site never had the key.
    foreach ($bundle['pages'] as &$row) {
        unset($row['page_settings']);
    }
    unset($row);

    expect(app(SiteKit::class)->diff($bundle)['pages']['changed'])->toBe([]);
});

it('propagates an explicit clear', function (): void {
    $user = pageSettingsEditor();

    $page = pageWithSettings($user, 'FAQ', 'ps-faq', []);
    $bundle = app(SiteKit::class)->build();

    // The override comes back locally after the export…
    $page->setAttribute('page_settings', ['style' => ['background' => '#585555']]);
    $page->save();

    // …and the kit's [] clears it again: present-and-empty is a decision.
    app(SiteKit::class)->apply($bundle, $user->id);

    expect(Entry::type('page')->where('slug', 'ps-faq')->firstOrFail()->getAttribute('page_settings'))
        ->toBe([]);
});
