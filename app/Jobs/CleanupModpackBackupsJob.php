<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Deletes local file-content backups (storage/app/modpackinstaller/backups/{job_id}/...)
 * older than a fixed horizon. A flat age-based sweep, not a
 * reference-counted/DAG-aware system - deliberately simple, since the
 * alternative (tracking exactly which backups are still a valid
 * rollback/uninstall target across branching history) is a lot of
 * complexity for a low-traffic, admin-facing extension. A rollback/uninstall
 * that references a swept job's backup fails cleanly (missing file on disk)
 * rather than corrupting anything.
 *
 * Dispatched opportunistically after every successful install
 * (InstallController::store()) rather than on a real schedule, since it's
 * unverified whether conf.yml's `data.console` hook actually auto-registers
 * extension console commands in this Blueprint version - see the
 * CleanupModpackBackups Artisan command for the same logic exposed for
 * manual/cron use once that's confirmed to work.
 */
class CleanupModpackBackupsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 1;

    public function __construct(private int $olderThanDays = 30)
    {
    }

    public function handle(): void
    {
        $root = storage_path('app/modpackinstaller/backups');

        if (!is_dir($root)) {
            return;
        }

        $cutoff = time() - ($this->olderThanDays * 86400);

        foreach (glob($root . '/job-*', GLOB_ONLYDIR) ?: [] as $jobDir) {
            if (filemtime($jobDir) < $cutoff) {
                $this->rrmdir($jobDir);
            }
        }
    }

    private function rrmdir(string $dir): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($files as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }

        @rmdir($dir);
    }
}
