<?php

declare(strict_types=1);

namespace Magna\Media;

use Illuminate\Support\Facades\Storage;
use Magna\Media\Events\MediaCreated;

/**
 * The one entry point for putting an uploaded file into the media library.
 *
 * Wraps MediaIngestor with the two things every upload path needs and none
 * should hand-roll: the MediaCreated event (the Management API and the admin
 * panel both used to differ — only the API fired it, so webhooks and cache
 * invalidation never saw panel uploads), and cleanup of the raw file a
 * Filament upload field leaves on the public disk before ingest ever runs.
 */
final class MediaUploadService
{
    public function __construct(private readonly MediaIngestor $ingestor) {}

    /**
     * Ingest a file that lives outside managed storage (e.g. a PHP temp
     * upload) and announce it.
     */
    public function ingest(
        string $sourcePath,
        string $originalFilename,
        ?string $disk = null,
        ?string $folderId = null,
        ?string $alt = null,
        ?string $title = null,
    ): Media {
        $media = $this->ingestor->ingest($sourcePath, $originalFilename, $disk, $folderId, $alt, $title);

        $actor = auth()->id();
        event(new MediaCreated($media, $actor === null ? null : (string) $actor));

        return $media;
    }

    /**
     * Ingest a raw upload already written to $disk at $storedPath, and delete
     * that raw file whether or not ingest succeeds — it is unsanitised, and
     * on failure nothing else would ever remove it.
     */
    public function ingestStoredUpload(
        string $disk,
        string $storedPath,
        ?string $folderId = null,
        ?string $alt = null,
        ?string $title = null,
    ): Media {
        try {
            return $this->ingest(
                Storage::disk($disk)->path($storedPath),
                basename($storedPath),
                $disk,
                $folderId,
                $alt,
                $title,
            );
        } finally {
            Storage::disk($disk)->delete($storedPath);
        }
    }
}
