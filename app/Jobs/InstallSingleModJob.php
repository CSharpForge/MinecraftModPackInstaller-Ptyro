<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs;

use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Services\Servers\ReinstallServerService;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob as ModpackInstallJobModel;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJobFile;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModInstallState;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\FileBackupService;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ModpackSourceFactory;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\FileHashVerifier;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModFileSetDiffer;

/**
 * Installs (or updates) exactly one mod jar - no zip/manifest involved, just
 * resolving a single file reference via the job's ModpackSource and writing
 * it. Deliberately much leaner than InstallModpackJob: ModpackSource's
 * resolveModpackZip() is generic enough to resolve any single file by
 * project+file reference (CurseForge's getFile()/Modrinth's getVersion()
 * both work for any file regardless of category), so it's reused as-is here
 * rather than needing a new interface method.
 */
class InstallSingleModJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 1;

    private const DEFAULT_BACKUP_MAX_FILE_SIZE_MB = 25;

    public function __construct(private int $jobId)
    {
    }

    public function handle(
        BlueprintExtensionLibrary $blueprint,
        DaemonFileRepository $fileRepository,
        ReinstallServerService $reinstallService,
    ): void {
        /** @var ModpackInstallJobModel $job */
        $job = ModpackInstallJobModel::query()->findOrFail($this->jobId);
        $server = $job->server;

        $source = ModpackSourceFactory::make($job->source ?: ModpackSourceFactory::default(), $blueprint);

        $backupMaxMb = (int) $blueprint->dbGet('modpackinstaller', 'config:backup_max_file_size_mb', self::DEFAULT_BACKUP_MAX_FILE_SIZE_MB);
        $backupService = new FileBackupService(
            storage_path('app/modpackinstaller/backups'),
            max(1, $backupMaxMb) * 1024 * 1024,
        );

        $tmpPath = null;

        try {
            $job->update(['status' => ModpackInstallJobModel::STATUS_DOWNLOADING]);
            $job->appendLog('Resolving mod file...');

            $resolved = $source->resolveModpackZip([
                'project_id' => $job->source_project_id,
                'file_id' => $job->source_file_id,
            ]);
            $downloadUrl = $resolved['downloadUrl'] ?? null;
            $fileName = $resolved['fileName'] ?? null;

            if (!$downloadUrl || !$fileName) {
                throw new \RuntimeException('Could not resolve a download URL for this mod file. It may be blocked from third-party downloads by the author.');
            }

            $job->update([
                'modpack_name' => $job->modpack_name ?: ($resolved['name'] ?? null),
                'file_name' => $fileName,
            ]);

            $tmpPath = sys_get_temp_dir() . '/mpi-mod-' . $job->id . '.jar';
            $job->appendLog('Downloading ' . $fileName . '...');
            $source->download($downloadUrl, $tmpPath);

            $content = file_get_contents($tmpPath);
            if ($content === false) {
                throw new \RuntimeException('Downloaded mod file could not be read from disk.');
            }

            if (!FileHashVerifier::matches($resolved['sha1'] ?? null, $content)) {
                throw new \RuntimeException('Downloaded file does not match the expected checksum.');
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $fileRepository->setServer($server);

            $newPath = 'mods/' . $fileName;

            if ($job->job_type === ModpackInstallJobModel::TYPE_MOD_UPDATE && $job->previous_job_id) {
                $this->removeStaleVersion($fileRepository, $backupService, $job, $newPath);
            }

            $written = $backupService->snapshotAndWrite($fileRepository, $job, $newPath, ModpackInstallJobFile::TYPE_MOD, $content);

            if (!$written) {
                throw new \RuntimeException(sprintf('Could not safely determine what was already at %s - aborting.', $newPath));
            }

            $job->appendLog('Triggering server reinstall so the egg picks up the new file...');
            try {
                $reinstallService->handle($server);
            } catch (Throwable $exception) {
                $job->appendLog('Reinstall trigger failed (file was still installed): ' . $exception->getMessage());
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_COMPLETED]);
            $job->appendLog('Mod install complete.');

            // Only a completed job ever advances "what's currently installed" -
            // a failure below this point must not leave the state pointer stale.
            ModInstallState::forServerAndMod($server, $job->source, $job->source_project_id)
                ->update(['current_job_id' => $job->id]);
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        } finally {
            if ($tmpPath) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * If updating to a version whose jar filename differs from the previous
     * version's, remove the old file first (backing it up in case of a
     * later uninstall) so both don't linger on the server at once.
     */
    private function removeStaleVersion(
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        string $newPath,
    ): void {
        $previousPath = ModpackInstallJobFile::query()
            ->where('modpack_install_job_id', $job->previous_job_id)
            ->where('file_type', ModpackInstallJobFile::TYPE_MOD)
            ->where('action', ModpackInstallJobFile::ACTION_WRITE)
            ->value('relative_path');

        $stale = ModFileSetDiffer::toRemove($previousPath ? [$previousPath] : [], [$newPath]);

        foreach ($stale as $path) {
            try {
                $backupService->snapshotAndDelete($fileRepository, $job, $path, ModpackInstallJobFile::TYPE_MOD);
                $job->appendLog(sprintf('Removed previous version at %s.', $path));
            } catch (Throwable $exception) {
                $job->appendLog(sprintf('Failed to remove previous version at %s: %s', $path, $exception->getMessage()));
            }
        }
    }
}
