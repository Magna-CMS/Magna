<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Magna\Admin\Resources\Entry\ListEntries;
use Magna\Auth\Role;
use Magna\Content\ContentType;
use Magna\Content\Entry;
use Magna\Content\EntryManager;
use Magna\Content\FieldTypeRegistry;
use Magna\Content\SchemaRegistry;
use Magna\Content\SchemaSyncer;
use Magna\Contracts\ExtendsEntryTable;
use Magna\Plugins\Manifest;
use Magna\Plugins\Plugin;
use Magna\Plugins\PluginContractWirer;
use Magna\Users\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('magna'));

    $role = Role::factory()->create(['is_super_admin' => true]);
    $user = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $user->assignRole($role);
    $this->actingAs($user);
});

function entryTableRegisterType(string $handle): void
{
    $registry = app(SchemaRegistry::class);
    $registry->register(ContentType::fromArray([
        'handle' => $handle,
        'displayName' => 'Entry Table Test',
        'localizable' => false,
        'draftable' => true,
        'fields' => [['handle' => 'title', 'type' => 'text']],
    ], app(FieldTypeRegistry::class)));
    app(SchemaSyncer::class)->syncAll($registry, allowDestructive: true);
}

/**
 * A plugin that adds one column and one filter to a single content type, or
 * one that blows up when asked.
 */
function entryTablePlugin(string $contentType, bool $throws = false): Plugin
{
    $manifest = Manifest::fromArray([
        'name' => $throws ? 'acme/broken' : 'acme/table',
        'displayName' => 'Entry Table Plugin',
        'description' => 'An entry-table extension test plugin.',
        'version' => '1.0.0',
        'author' => 'Test Author',
        'license' => 'MIT',
        'compat' => ['magna' => '^1.0', 'php' => '^8.3'],
        'entry' => 'Test\\Plugin\\TestPlugin',
        'provides' => [],
        'permissions' => [],
    ]);

    return new class(app(), sys_get_temp_dir(), $manifest, $contentType, $throws) extends Plugin implements ExtendsEntryTable
    {
        public function __construct(
            Application $app,
            string $basePath,
            Manifest $manifest,
            private readonly string $contentType,
            private readonly bool $throws,
        ) {
            parent::__construct($app, $basePath, $manifest);
        }

        public function entryTableColumns(string $contentType): array
        {
            if ($this->throws) {
                throw new RuntimeException('column boom');
            }

            if ($contentType !== $this->contentType) {
                return [];
            }

            return [
                TextColumn::make('plugin_column')
                    ->state(fn (Entry $record): string => 'plugin saw '.$record->getAttribute('title')),
                'not a column',
            ];
        }

        public function entryTableFilters(string $contentType): array
        {
            if ($this->throws) {
                throw new RuntimeException('filter boom');
            }

            if ($contentType !== $this->contentType) {
                return [];
            }

            return [
                Filter::make('plugin_filter')
                    ->query(fn (Builder $query): Builder => $query->where('title', 'Alpha')),
                'not a filter',
            ];
        }
    };
}

function entryTableList(string $handle): Testable
{
    return Livewire::withQueryParams(['type' => $handle])->test(ListEntries::class);
}

it('adds a plugin\'s column and filter to the list of its content type only', function (): void {
    entryTableRegisterType('table_ext');
    entryTableRegisterType('table_ext_other');
    (new PluginContractWirer(app()))->wire(entryTablePlugin('table_ext'));

    $alpha = app(EntryManager::class)->create('table_ext', ['title' => 'Alpha']);
    $beta = app(EntryManager::class)->create('table_ext', ['title' => 'Beta']);

    // Filtering is a Livewire update with no ?type= on it, so this also proves
    // the contributions survive past the mounting request.
    entryTableList('table_ext')
        ->assertTableColumnExists('plugin_column')
        ->assertTableFilterExists('plugin_filter')
        ->assertSee('plugin saw Beta')
        ->filterTable('plugin_filter')
        ->assertCanSeeTableRecords([$alpha])
        ->assertCanNotSeeTableRecords([$beta])
        ->assertTableColumnExists('plugin_column');

    $other = entryTableList('table_ext_other')->assertTableColumnExists('status');

    expect($other->instance()->getTable()->getColumn('plugin_column'))->toBeNull()
        ->and($other->instance()->getTable()->getFilter('plugin_filter'))->toBeNull();
});

it('keeps the list working when a plugin throws, and keeps the other plugins\' additions', function (): void {
    entryTableRegisterType('table_ext_broken');
    $wirer = new PluginContractWirer(app());
    $wirer->wire(entryTablePlugin('table_ext_broken', throws: true));
    $wirer->wire(entryTablePlugin('table_ext_broken'));
    $entry = app(EntryManager::class)->create('table_ext_broken', ['title' => 'Alpha']);

    Log::spy();

    entryTableList('table_ext_broken')
        ->assertOk()
        ->assertCanSeeTableRecords([$entry])
        ->assertTableColumnExists('status')
        ->assertTableColumnExists('plugin_column')
        ->assertTableFilterExists('plugin_filter');

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => str_contains($message, 'column boom'));
    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => str_contains($message, 'filter boom'));
});
