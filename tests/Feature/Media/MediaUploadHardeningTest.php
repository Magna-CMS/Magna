<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Magna\Media\Events\MediaCreated;
use Magna\Media\Exceptions\MimeTypeNotAllowedException;
use Magna\Media\Media;
use Magna\Media\MediaUploadService;
use Magna\Media\MediaUrlResolver;
use Magna\Settings\UrlSettings;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('deletes the raw upload when ingest throws', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('media/raw-abc.php', '<?php echo "pwn";');

    expect(fn () => app(MediaUploadService::class)->ingestStoredUpload('public', 'media/raw-abc.php'))
        ->toThrow(MimeTypeNotAllowedException::class);

    Storage::disk('public')->assertMissing('media/raw-abc.php');
});

it('fires MediaCreated exactly once for a stored upload', function (): void {
    Storage::fake('public');
    Event::fake([MediaCreated::class]);
    Storage::disk('public')->put('media/raw-note.txt', 'hello');

    $media = app(MediaUploadService::class)->ingestStoredUpload('public', 'media/raw-note.txt');

    Event::assertDispatchedTimes(MediaCreated::class, 1);
    Storage::disk('public')->assertMissing('media/raw-note.txt');
    expect($media->mime_type)->toBe('text/plain');
});

it('keeps SVG and other non-inline-safe types off the CDN even when cdn_url is set', function (): void {
    $settings = UrlSettings::get();
    $settings->cdn_url = 'https://cdn.example.test';
    $settings->save();

    $svg = Media::factory()->create(['mime_type' => 'image/svg+xml', 'path' => 'media/2026/12/x.svg']);
    $png = Media::factory()->create(['mime_type' => 'image/png', 'path' => 'media/2026/12/x.png']);

    $resolver = app(MediaUrlResolver::class);

    expect($resolver->publicUrl($svg))->not->toContain('cdn.example.test')
        ->and($resolver->publicUrl($svg))->toContain('/_media/pub/')
        ->and($resolver->publicUrl($png))->toStartWith('https://cdn.example.test/');
});

it('prunes only stale raw uploads directly under media/', function (): void {
    Storage::fake('public');
    $disk = Storage::disk('public');
    $disk->put('media/old-raw.png', 'x');
    $disk->put('media/new-raw.png', 'x');
    $disk->put('media/2026/12/managed.png', 'x');
    touch($disk->path('media/old-raw.png'), now()->subDays(2)->getTimestamp());

    $this->artisan('magna:media:prune-orphans')->assertSuccessful();

    $disk->assertMissing('media/old-raw.png');
    $disk->assertExists('media/new-raw.png');
    $disk->assertExists('media/2026/12/managed.png');
});

it('never deletes a stored upload outside the raw upload directory', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('branding/logo.txt', 'hello');

    app(MediaUploadService::class)->ingestStoredUpload('public', 'branding/logo.txt');

    Storage::disk('public')->assertExists('branding/logo.txt');
});

it('never prunes a stale media/ root file that a library row still points at', function (): void {
    Storage::fake('public');
    $disk = Storage::disk('public');
    $disk->put('media/legacy.png', 'x');
    $disk->put('media/orphan.png', 'x');
    foreach (['media/legacy.png', 'media/orphan.png'] as $path) {
        touch($disk->path($path), now()->subDays(3)->getTimestamp());
    }
    Media::factory()->create(['mime_type' => 'image/png', 'path' => 'media/legacy.png']);

    $this->artisan('magna:media:prune-orphans')->assertSuccessful();

    $disk->assertExists('media/legacy.png');
    $disk->assertMissing('media/orphan.png');
});
