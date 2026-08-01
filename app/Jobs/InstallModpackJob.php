<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs;

use ZipArchive;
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
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallState;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\CurseForgeClient;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\FileBackupService;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ServerEggInspector;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\EggCompatibilityChecker;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModFileSetDiffer;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModpackManifest;

class InstallModpackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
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

        $client = new CurseForgeClient($blueprint->dbGet('modpackinstaller', 'config:curseforge_api_key'));
        $workdir = storage_path('app/modpackinstaller/job-' . $job->id);

        $backupMaxMb = (int) $blueprint->dbGet('modpackinstaller', 'config:backup_max_file_size_mb', self::DEFAULT_BACKUP_MAX_FILE_SIZE_MB);
        $backupService = new FileBackupService(
            storage_path('app/modpackinstaller/backups'),
            max(1, $backupMaxMb) * 1024 * 1024,
        );

        $fileErrors = 0;

        try {
            @mkdir($workdir, 0755, true);

            $job->update(['status' => ModpackInstallJobModel::STATUS_DOWNLOADING]);
            $job->appendLog('Resolving modpack file from CurseForge...');

            $file = $client->getFile($job->curseforge_mod_id, $job->curseforge_file_id);
            $downloadUrl = $file['downloadUrl'] ?? null;

            if (!$downloadUrl) {
                throw new \RuntimeException('CurseForge did not provide a download URL for this file. It may be blocked from third-party downloads by the author.');
            }

            $job->update([
                'modpack_name' => $job->modpack_name ?: ($file['displayName'] ?? null),
                'file_name' => $file['fileName'] ?? null,
            ]);

            $zipPath = $workdir . '/modpack.zip';
            $job->appendLog('Downloading ' . ($file['fileName'] ?? 'modpack') . '...');
            $client->download($downloadUrl, $zipPath);

            $extractDir = $workdir . '/extracted';
            @mkdir($extractDir, 0755, true);

            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Could not open downloaded modpack archive.');
            }
            $zip->extractTo($extractDir);
            $zip->close();

            $manifestPath = $extractDir . '/manifest.json';
            if (!is_file($manifestPath)) {
                throw new \RuntimeException('This file does not contain a valid CurseForge modpack manifest.json.');
            }

            $manifest = ModpackManifest::fromJson(file_get_contents($manifestPath));

            $eggInfo = (new ServerEggInspector())->describe($server);
            $compatibility = EggCompatibilityChecker::check(
                $manifest->modLoader,
                $manifest->minecraftVersion,
                $eggInfo['eggName'],
                $eggInfo['dockerImage'],
                $eggInfo['startupCommand'],
            );

            $job->update([
                'minecraft_version' => $manifest->minecraftVersion,
                'mod_loader' => $manifest->modLoader,
                'egg_compatibility' => $compatibility,
            ]);
            $job->appendLog(sprintf(
                'Modpack targets Minecraft %s / %s.',
                $manifest->minecraftVersion ?? 'unknown',
                $manifest->modLoader ?? 'unknown loader'
            ));
            $job->appendLog(match ($compatibility['result']) {
                EggCompatibilityChecker::RESULT_MATCH => 'Compatibility check: this modpack looks compatible with your server\'s egg.',
                EggCompatibilityChecker::RESULT_MISMATCH => 'Compatibility check: WARNING - ' . implode(' ', $compatibility['reasons']),
                default => 'Compatibility check: could not automatically determine your server\'s mod loader. Verify manually.',
            });

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $fileRepository->setServer($server);

            $excludedFileIds = $job->excluded_file_ids ?? [];
            $fileIds = empty($excludedFileIds)
                ? $manifest->modFileIds
                : array_values(array_diff($manifest->modFileIds, $excludedFileIds));

            if (!empty($excludedFileIds)) {
                $job->appendLog(sprintf('Excluding %d mod(s) per your selection.', count(array_intersect($excludedFileIds, $manifest->modFileIds))));
            }

            $fileErrors += $this->installMods($client, $fileRepository, $backupService, $job, $fileIds);
            $fileErrors += $this->installOverrides($fileRepository, $backupService, $job, $extractDir . '/' . $manifest->overridesFolder);

            $job->appendLog('Triggering server reinstall so the egg picks up the new files...');
            try {
                $reinstallService->handle($server);
            } catch (Throwable $exception) {
                $job->appendLog('Reinstall trigger failed (files were still installed): ' . $exception->getMessage());
            }

            if ($fileErrors > 0) {
                $job->update(['has_file_errors' => true]);
                $job->appendLog(sprintf('Finished with %d file error(s) - see the log above for which files were skipped.', $fileErrors));
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_COMPLETED]);
            $job->appendLog('Modpack install complete.');

            // Only a completed job ever advances "what's currently installed" -
            // a failure below this point must not leave the state pointer stale.
            ModpackInstallState::forServer($server)->update(['current_job_id' => $job->id]);
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        } finally {
            $this->rrmdir($workdir);
        }
    }

    /**
     * Resolve every mod referenced by the manifest via CurseForge's bulk
     * files endpoint. For an update, first removes any previously-installed
     * mod jar that's no longer part of the new set (backing it up first, in
     * case of a later uninstall/rollback), then writes the new set - each
     * write is itself backed up if it's overwriting something.
     *
     * A single mod failing to resolve/download/write is logged and skipped
     * rather than aborting the whole install; the caller tracks the count.
     *
     * @param int[] $fileIds
     * @return int number of per-mod failures
     */
    private function installMods(
        CurseForgeClient $client,
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        array $fileIds,
    ): int {
        $errors = 0;
        $resolved = $client->getFiles($fileIds);

        $job->appendLog(sprintf('Installing %d mods...', count($resolved)));

        $newPaths = array_values(array_filter(array_map(
            static fn (array $modFile) => isset($modFile['fileName']) ? 'mods/' . $modFile['fileName'] : null,
            $resolved,
        )));

        if ($job->job_type === ModpackInstallJobModel::TYPE_UPDATE) {
            $errors += $this->removeStaleMods($fileRepository, $backupService, $job, $newPaths);
        }

        foreach ($resolved as $index => $modFile) {
            $downloadUrl = $modFile['downloadUrl'] ?? null;
            $fileName = $modFile['fileName'] ?? null;

            if (!$downloadUrl || !$fileName) {
                $job->appendLog(sprintf('Skipping mod %s: no direct download URL available.', $modFile['displayName'] ?? $modFile['id'] ?? 'unknown'));
                continue;
            }

            $tmpPath = sys_get_temp_dir() . '/mpi-' . $job->id . '-' . $modFile['id'] . '.jar';

            try {
                $client->download($downloadUrl, $tmpPath);
                $content = file_get_contents($tmpPath);

                if ($content === false) {
                    throw new \RuntimeException('Downloaded mod file could not be read from disk.');
                }

                $written = $backupService->snapshotAndWrite($fileRepository, $job, 'mods/' . $fileName, ModpackInstallJobFile::TYPE_MOD, $content);

                if (!$written) {
                    $errors++;
                    $job->appendLog(sprintf('Skipping mods/%s: could not safely determine what was already there.', $fileName));
                }
            } catch (Throwable $exception) {
                $errors++;
                $job->appendLog(sprintf('Failed to install mods/%s: %s', $fileName, $exception->getMessage()));
            } finally {
                @unlink($tmpPath);
            }

            if (($index + 1) % 10 === 0) {
                $job->appendLog(sprintf('Processed %d/%d mods...', $index + 1, count($resolved)));
            }
        }

        return $errors;
    }

    /**
     * @param string[] $newPaths mods/{fileName} paths the new manifest resolves to
     * @return int number of removals that failed
     */
    private function removeStaleMods(
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        array $newPaths,
    ): int {
        $errors = 0;

        $previousPaths = ModpackInstallJobFile::query()
            ->where('modpack_install_job_id', $job->previous_job_id)
            ->where('file_type', ModpackInstallJobFile::TYPE_MOD)
            ->where('action', ModpackInstallJobFile::ACTION_WRITE)
            ->pluck('relative_path')
            ->all();

        $stale = ModFileSetDiffer::toRemove($previousPaths, $newPaths);

        if (empty($stale)) {
            return 0;
        }

        $job->appendLog(sprintf('Removing %d mod(s) no longer in this modpack version...', count($stale)));

        foreach ($stale as $path) {
            try {
                $removed = $backupService->snapshotAndDelete($fileRepository, $job, $path, ModpackInstallJobFile::TYPE_MOD);

                if (!$removed) {
                    $errors++;
                    $job->appendLog(sprintf('Could not safely remove stale %s (left in place).', $path));
                }
            } catch (Throwable $exception) {
                $errors++;
                $job->appendLog(sprintf('Failed to remove stale %s: %s', $path, $exception->getMessage()));
            }
        }

        return $errors;
    }

    /**
     * Copy every file from the modpack's overrides/ folder onto the server,
     * preserving relative paths (e.g. config/, scripts/, server.properties).
     * Each file's prior content is backed up before being overwritten. A
     * single file failing to back up/write is logged and skipped rather
     * than aborting the whole install.
     *
     * @return int number of per-file failures
     */
    private function installOverrides(
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        string $overridesDir,
    ): int {
        if (!is_dir($overridesDir)) {
            return 0;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($overridesDir, \FilesystemIterator::SKIP_DOTS)
        );

        $errors = 0;
        $count = 0;

        foreach ($files as $file) {
            if ($file->isDir()) {
                continue;
            }

            $relative = ltrim(str_replace($overridesDir, '', $file->getPathname()), '/');

            try {
                $content = file_get_contents($file->getPathname());

                if ($content === false) {
                    throw new \RuntimeException('Could not read extracted override file.');
                }

                $written = $backupService->snapshotAndWrite($fileRepository, $job, $relative, ModpackInstallJobFile::TYPE_OVERRIDE, $content);

                if (!$written) {
                    $errors++;
                    $job->appendLog(sprintf('Skipping override %s: could not safely determine what was already there.', $relative));
                    continue;
                }

                $count++;
            } catch (Throwable $exception) {
                $errors++;
                $job->appendLog(sprintf('Failed to install override %s: %s', $relative, $exception->getMessage()));
            }
        }

        $job->appendLog(sprintf('Installed %d override file(s).', $count));

        return $errors;
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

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
