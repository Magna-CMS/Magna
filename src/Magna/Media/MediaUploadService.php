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
    /**
     * Where the admin upload field leaves raw files (see MediaResource's
     * FileUpload). Only files directly in here are treated as raw uploads the
     * service may delete; the prune command sweeps the same directory.
     */
    public const RAW_UPLOAD_DIRECTORY = 'media';

    public function __construct(private readonly MediaIngestor $ingestor) {}

    /**
     * Ingest a raw upload already written to $disk at $storedPath, and delete
     * that raw file whether or not ingest succeeds; it is unsanitised, and
     * on failure nothing else would ever remove it. A path outside the raw
     * upload directory is ingested but never deleted: callers pass arbitrary
     * form state, and a stored value is not ours to remove.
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
            if (self::isRawUpload($storedPath)) {
                Storage::disk($disk)->delete($storedPath);
            }
        }
    }

    public static function isRawUpload(string $path): bool
    {
        return ! str_contains($path, '..')
            && dirname(str_replace('\\', '/', $path)) === self::RAW_UPLOAD_DIRECTORY;
    }
}
