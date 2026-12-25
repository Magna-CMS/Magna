<?php

declare(strict_types=1);

namespace Magna\Media;

use Illuminate\Support\Facades\Storage;

/**
 * Entry point for ingesting a raw Filament upload into the media library.
 *
 * Wraps MediaIngestor with the cleanup every raw upload needs: the file a
 * Filament upload field leaves on the public disk before ingest ever runs is
 * unsanitised, and must go whether or not ingest succeeds.
 */
final class MediaUploadService
{
    public function __construct(private readonly MediaIngestor $ingestor) {}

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
            return $this->ingestor->ingest(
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
