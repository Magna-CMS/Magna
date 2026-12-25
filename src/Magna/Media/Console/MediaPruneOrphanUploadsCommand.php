<?php

declare(strict_types=1);

namespace Magna\Media\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Removes raw upload-field leftovers from the media disk.
 *
 * The admin upload field writes the raw, unsanitised file straight into
 * `media/` before the create hook runs. A form that is abandoned (tab closed,
 * validation never passed) leaves that file behind, publicly reachable.
 * Managed library files always live in `media/YYYY/mm/` or
 * `media/conversions/`, so any FILE sitting directly in `media/` and older
 * than the cutoff is an orphan.
 */
class MediaPruneOrphanUploadsCommand extends Command
{
    protected $signature = 'magna:media:prune-orphans {--hours=24 : Only delete files older than this many hours}';

    protected $description = 'Delete abandoned raw upload files left directly in media/ on the media disk.';

    public function handle(): int
    {
        $hours = $this->option('hours');
        $cutoff = now()->subHours(is_numeric($hours) ? max(1, (int) $hours) : 24)->getTimestamp();

        $diskName = config('magna.media.disk', 'public');
        $disk = Storage::disk(is_string($diskName) ? $diskName : 'public');

        $deleted = 0;
        foreach ($disk->files('media') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        $this->info("Removed {$deleted} orphaned upload(s).");

        return self::SUCCESS;
    }
}
