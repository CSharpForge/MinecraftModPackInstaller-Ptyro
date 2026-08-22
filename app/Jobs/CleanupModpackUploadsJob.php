<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Deletes locally-stored uploads (storage/app/mcmodpack/uploads/{uploadId})
 * older than a fixed horizon. Uploads are meant to live only as long as one
 * preview+install (or a single mod install) cycle takes - minutes, not days -
 * so the default retention here is far shorter than
 * CleanupModpackBackupsJob's. This still has to be a sweep rather than
 * deleting right after use: PreviewModpackJob and InstallModpackJob each
 * independently copy the same uploaded zip (see the Architecture note on mod
 * exclusion needing a throwaway preview job), and a user can also upload a
 * file and simply never start the preview at all, leaving nothing to key a
 * delete off of.
 *
 * Dispatched opportunistically after every upload (UploadController::store())
 * rather than on a real schedule, for the same unconfirmed `data.console`
 * hook reason documented on CleanupModpackBackupsJob.
 */
class CleanupModpackUploadsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 1;

    public function __construct(private int $olderThanHours = 24)
    {
    }

    public function handle(): void
    {
        $root = storage_path('app/mcmodpack/uploads');

        if (!is_dir($root)) {
            return;
        }

        $cutoff = time() - ($this->olderThanHours * 3600);

        foreach (glob($root . '/*') ?: [] as $path) {
            if (is_file($path) && filemtime($path) < $cutoff) {
                @unlink($path);
            }
        }
    }
}
