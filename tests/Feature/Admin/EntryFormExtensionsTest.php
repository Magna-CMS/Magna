<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Magna\Admin\Resources\Entry\CreateEntry;
use Magna\Auth\Role;
use Magna\Content\ContentType;
use Magna\Content\FieldTypeRegistry;
use Magna\Content\SchemaRegistry;
use Magna\Content\SchemaSyncer;
use Magna\Contracts\ExtendsEntryForm;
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

function entryFormRegisterType(string $handle): void
{
    $registry = app(SchemaRegistry::class);
    $registry->register(ContentType::fromArray([
        'handle' => $handle,
        'displayName' => 'Entry Form Test',
        'localizable' => false,
        'draftable' => true,
        'fields' => [['handle' => 'title', 'type' => 'text']],
    ], app(FieldTypeRegistry::class)));
    app(SchemaSyncer::class)->syncAll($registry, allowDestructive: true);
}

/** A plugin that adds one field to the entry form, or one that blows up when asked. */
function entryFormPlugin(bool $throws = false): Plugin
{
    $manifest = Manifest::fromArray([
        'name' => $throws ? 'acme/broken' : 'acme/form',
        'displayName' => 'Entry Form Plugin',
        'description' => 'An entry-form extension test plugin.',
        'version' => '1.0.0',
        'author' => 'Test Author',
        'license' => 'MIT',
        'compat' => ['magna' => '^1.0', 'php' => '^8.3'],
        'entry' => 'Test\\Plugin\\TestPlugin',
        'provides' => [],
        'permissions' => [],
    ]);

    return new class(app(), sys_get_temp_dir(), $manifest, $throws) extends Plugin implements ExtendsEntryForm
    {
        public function __construct(
            Application $app,
            string $basePath,
            Manifest $manifest,
            private readonly bool $throws,
        ) {
            parent::__construct($app, $basePath, $manifest);
        }

        public function entryFormExtensions(string $typeHandle): array
        {
            if ($this->throws) {
                throw new RuntimeException('form boom');
            }

            return [TextInput::make('plugin_field'), 'not a component'];
        }
    };
}

it('keeps the form working when a plugin throws, and keeps the other plugins\' fields', function (): void {
    entryFormRegisterType('form_ext_broken');
    $wirer = new PluginContractWirer(app());
    $wirer->wire(entryFormPlugin(throws: true));
    $wirer->wire(entryFormPlugin());

    Log::spy();

    Livewire::withQueryParams(['type' => 'form_ext_broken'])
        ->test(CreateEntry::class)
        ->assertOk()
        ->assertFormFieldExists('title')
        ->assertFormFieldExists('plugin_field');

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => str_contains($message, 'form boom'));
});
