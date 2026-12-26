<?php

declare(strict_types=1);

use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Magna\Admin\Resources\Media\CreateMedia;
use Magna\Admin\Resources\Media\EditMedia;
use Magna\Admin\Resources\Media\ListMedia;
use Magna\Auth\Role;
use Magna\Media\Events\MediaCreated;
use Magna\Media\Events\MediaDeleted;
use Magna\Media\Media;
use Magna\Users\User;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Plugins and webhooks listen to MediaCreated / MediaDeleted. The Management
 * API fires them; the admin panel's own upload and delete paths have to as
 * well, with the signed-in user as the actor.
 */
beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('magna'));
    Event::fake([MediaCreated::class, MediaDeleted::class]);

    $role = Role::factory()->create(['is_super_admin' => true]);
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now()]);
    $this->admin->assignRole($role);
    $this->actingAs($this->admin);
});

it('fires MediaCreated when media is uploaded in the admin panel', function (): void {
    Livewire::test(CreateMedia::class)
        ->fillForm(['file' => UploadedFile::fake()->image('photo.png', 20, 20)])
        ->call('create')
        ->assertHasNoErrors();

    $media = Media::query()->latest('created_at')->firstOrFail();

    Event::assertDispatchedTimes(MediaCreated::class, 1);
    Event::assertDispatched(
        MediaCreated::class,
        fn (MediaCreated $e): bool => $e->media->is($media) && $e->actorId === (string) $this->admin->getKey(),
    );
});

it('fires MediaDeleted when media is deleted from the edit page', function (): void {
    $media = Media::factory()->create();

    Livewire::test(EditMedia::class, ['record' => $media->getKey()])
        ->callAction(DeleteAction::class);

    Event::assertDispatchedTimes(MediaDeleted::class, 1);
    Event::assertDispatched(
        MediaDeleted::class,
        fn (MediaDeleted $e): bool => $e->media->is($media) && $e->actorId === (string) $this->admin->getKey(),
    );
});

it('fires MediaDeleted when media is deleted from the list table', function (): void {
    $media = Media::factory()->create();

    Livewire::test(ListMedia::class)
        ->callAction(TestAction::make('delete')->table($media));

    Event::assertDispatchedTimes(MediaDeleted::class, 1);
    Event::assertDispatched(
        MediaDeleted::class,
        fn (MediaDeleted $e): bool => $e->media->is($media) && $e->actorId === (string) $this->admin->getKey(),
    );
});

it('fires MediaDeleted when media is deleted from the gallery view', function (): void {
    $media = Media::factory()->create();

    Livewire::test(ListMedia::class)->call('deleteGalleryItem', $media->getKey());

    Event::assertDispatchedTimes(MediaDeleted::class, 1);
    Event::assertDispatched(
        MediaDeleted::class,
        fn (MediaDeleted $e): bool => $e->media->is($media) && $e->actorId === (string) $this->admin->getKey(),
    );
});
