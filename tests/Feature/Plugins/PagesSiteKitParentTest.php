<?php

declare(strict_types=1);

/**
 * The site kit's `parent` key: a kit page nests under another by slug (or by
 * path where a slug repeats), whatever order the kit lists them in, through
 * every door a kit comes in by — sync, demo import, export round-trip.
 */

use Magna\Auth\Role;
use Magna\Content\Entry;
use Magna\Content\EntryManager;
use Magna\Pages\SiteKit\SiteKit;
use Magna\Plugins\PluginManager;
use Magna\Testing\PluginTestCase;
use Magna\Users\User;

uses(PluginTestCase::class);

function parentKitUser(): User
{
    skipWithoutDevPlugin('magna-cms/pages');
    app(PluginManager::class)->enable('magna-cms/pages');

    $user = User::factory()->create();
    $role = Role::factory()->create();
    $role->grant('panel.access', 'pages.content', 'pages.layout', 'pages.publish', 'pages.settings');
    $user->assignRole($role);

    return $user;
}

/**
 * @param  list<array<string, mixed>>  $pages
 * @return array<string, mixed>
 */
function parentKit(array $pages): array
{
    return ['format' => 'magna-site-kit', 'version' => SiteKit::VERSION, 'pages' => $pages];
}

/** @return array<string, mixed> */
function parentKitRow(string $slug, array $extra = []): array
{
    return ['title' => ucfirst($slug), 'slug' => $slug, 'status' => 'published', 'blocks_data' => [], ...$extra];
}

function parentKitPath(string $slug): ?string
{
    return Entry::type('page')->where('slug', $slug)->firstOrFail()->path;
}

it('nests kit pages under their parent even when a child is listed first', function (): void {
    $author = parentKitUser();

    app(SiteKit::class)->apply(parentKit([
        parentKitRow('acme', ['parent' => 'case-studies']),
        parentKitRow('globex', ['parent' => 'case-studies']),
        parentKitRow('case-studies'),
    ]), $author->id);

    expect(parentKitPath('case-studies'))->toBe('case-studies')
        ->and(parentKitPath('acme'))->toBe('case-studies/acme')
        ->and(parentKitPath('globex'))->toBe('case-studies/globex');

    $this->get('/case-studies/acme')->assertOk();
});

it('resolves a parent given as a path, for a slug that repeats under different parents', function (): void {
    $author = parentKitUser();

    app(SiteKit::class)->apply(parentKit([
        parentKitRow('deep', ['parent' => 'work/overview']),
        parentKitRow('overview', ['parent' => 'work']),
        parentKitRow('work'),
    ]), $author->id);

    expect(parentKitPath('deep'))->toBe('work/overview/deep');
});

it('nests demo content under a parent the site already has', function (): void {
    $author = parentKitUser();
    app(EntryManager::class)->create('page', ['title' => 'Case studies', 'slug' => 'case-studies', 'blocks_data' => []], $author->id);

    $counts = app(SiteKit::class)->applyMissing(parentKit([
        parentKitRow('case-studies'),
        parentKitRow('acme', ['parent' => 'case-studies']),
    ]), $author->id);

    expect($counts['created'])->toBe(1)
        ->and($counts['skipped'])->toBe(1)
        ->and(parentKitPath('acme'))->toBe('case-studies/acme');
});

it('honours parent through magna:site:sync', function (): void {
    parentKitUser();

    $file = tempnam(sys_get_temp_dir(), 'kit');
    file_put_contents($file, (string) json_encode(parentKit([
        parentKitRow('acme', ['parent' => 'case-studies']),
        parentKitRow('case-studies'),
    ])));

    try {
        $this->artisan('magna:site:sync', ['path' => $file])->assertSuccessful();
    } finally {
        @unlink($file);
    }

    expect(parentKitPath('acme'))->toBe('case-studies/acme');
});

it('exports parent and rebuilds the tree on a fresh environment', function (): void {
    $author = parentKitUser();
    $manager = app(EntryManager::class);
    $parent = $manager->create('page', ['title' => 'Case studies', 'slug' => 'case-studies', 'blocks_data' => []], $author->id);
    $manager->create('page', ['title' => 'Acme', 'slug' => 'acme', 'parent_id' => (string) $parent->getKey(), 'blocks_data' => []], $author->id);

    $bundle = app(SiteKit::class)->build();
    $acmeRow = collect($bundle['pages'])->firstWhere('slug', 'acme');
    expect($acmeRow['parent'] ?? null)->toBe('case-studies');

    Entry::type('page')->delete();
    app(SiteKit::class)->apply($bundle, $author->id);

    expect(parentKitPath('acme'))->toBe('case-studies/acme');
});

it('leaves a parent alone when the key is absent, and un-nests on an explicit null', function (): void {
    $author = parentKitUser();
    $kits = app(SiteKit::class);
    $kits->apply(parentKit([parentKitRow('case-studies'), parentKitRow('acme', ['parent' => 'case-studies'])]), $author->id);

    $kits->apply(parentKit([parentKitRow('acme', ['title' => 'Acme Inc'])]), $author->id);
    expect(parentKitPath('acme'))->toBe('case-studies/acme');

    $kits->apply(parentKit([parentKitRow('acme', ['parent' => null])]), $author->id);
    expect(parentKitPath('acme'))->toBe('acme');
});
