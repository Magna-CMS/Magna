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
    /**
     * Where the admin upload field leaves raw files (see MediaResource's
     * FileUpload). Only files directly in here are treated as raw uploads the
     * service may delete; the prune command sweeps the same directory.
     */
    public const RAW_UPLOAD_DIRECTORY = 'media';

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
            return $this->ingest(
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
