<?php

declare(strict_types=1);

namespace Magna\Settings;

class MediaSettings extends Settings
{
    /** Maximum upload size in bytes for raster images (JPEG, PNG, GIF, WebP, AVIF). */
    public int $max_image_upload_bytes = 20_971_520; // 20 MB

    /** Maximum upload size in bytes for SVG files. */
    public int $max_svg_upload_bytes = 2_097_152; // 2 MB

    /** Maximum upload size in bytes for documents (PDF etc.). */
    public int $max_document_upload_bytes = 52_428_800; // 50 MB

    /** JPEG/WebP encoding quality used during ingest re-encoding (1–100). */
    public int $default_image_quality = 90;

    /** Generate WebP conversion presets for uploaded raster images. */
    public bool $webp_enabled = true;

    /** Generate AVIF conversion presets for uploaded raster images (best-effort; skipped if GD lacks libavif). */
    public bool $avif_enabled = false;

    /** The upload ceiling in bytes that applies to a content-sniffed MIME type. */
    public function maxUploadBytesFor(string $mime): int
    {
        // Video and audio reuse the document size cap (raise
        // max_document_upload_bytes if larger files are needed).
        if (str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/')) {
            return $this->max_document_upload_bytes;
        }

        if ($mime === 'image/svg+xml') {
            return $this->max_svg_upload_bytes;
        }

        // Everything that is not a picture is a document as far as the ceiling
        // is concerned. Asked this way round rather than by listing every type,
        // because a list is what fell out of step when the allowlist grew: a
        // spreadsheet added to one and not the other silently inherited the
        // image limit, which is the smaller of the two.
        return str_starts_with($mime, 'image/')
            ? $this->max_image_upload_bytes
            : $this->max_document_upload_bytes;
    }
}
