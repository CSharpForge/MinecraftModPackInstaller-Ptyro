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
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\FileBackupService;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ModpackSourceFactory;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ServerEggInspector;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\Contracts\ModpackSource;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\EggCompatibilityChecker;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\FileHashVerifier;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\MemoryAdvisor;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModFileSetDiffer;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedModEntry;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\TempDirectory;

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

        $source = ModpackSourceFactory::make($job->source ?: ModpackSourceFactory::default(), $blueprint);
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
            $job->appendLog('Resolving modpack file...');

            $resolvedZip = $source->resolveModpackZip([
                'project_id' => $job->source_project_id,
                'file_id' => $job->source_file_id,
            ]);
            $downloadUrl = $resolvedZip['downloadUrl'] ?? null;

            if (!$downloadUrl) {
                throw new \RuntimeException('Could not resolve a download URL for this file. It may be blocked from third-party downloads by the author.');
            }

            $job->update([
                'modpack_name' => $job->modpack_name ?: ($resolvedZip['name'] ?? null),
                'file_name' => $resolvedZip['fileName'] ?? null,
            ]);

            $zipPath = $workdir . '/modpack.zip';
            $job->appendLog('Downloading ' . ($resolvedZip['fileName'] ?? 'modpack') . '...');
            $source->download($downloadUrl, $zipPath);

            $extractDir = $workdir . '/extracted';
            @mkdir($extractDir, 0755, true);

            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Could not open downloaded modpack archive.');
            }
            $zip->extractTo($extractDir);
            $zip->close();

            $manifest = $source->parseManifest($extractDir);
            $modLoader = $manifest->loaderDisplayString();

            $eggInfo = (new ServerEggInspector())->describe($server);
            $compatibility = EggCompatibilityChecker::check(
                $modLoader,
                $manifest->minecraftVersion,
                $eggInfo['eggName'],
                $eggInfo['dockerImage'],
                $eggInfo['startupCommand'],
            );

            $memoryReason = MemoryAdvisor::reason($manifest->recommendedMemoryMb, $manifest->minimumMemoryMb, $server->memory);
            if ($memoryReason) {
                $compatibility['reasons'][] = $memoryReason;
            }

            $job->update([
                'minecraft_version' => $manifest->minecraftVersion,
                'mod_loader' => $modLoader,
                'egg_compatibility' => $compatibility,
            ]);
            $job->appendLog(sprintf(
                'Modpack targets Minecraft %s / %s.',
                $manifest->minecraftVersion ?? 'unknown',
                $modLoader ?? 'unknown loader'
            ));
            $job->appendLog(match ($compatibility['result']) {
                EggCompatibilityChecker::RESULT_MATCH => 'Compatibility check: this modpack looks compatible with your server\'s egg.',
                EggCompatibilityChecker::RESULT_MISMATCH => 'Compatibility check: WARNING - ' . implode(' ', $compatibility['reasons']),
                default => 'Compatibility check: could not automatically determine your server\'s mod loader. Verify manually.',
            });

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $fileRepository->setServer($server);

            $excludedFileIds = $job->excluded_file_ids ?? [];
            $mods = empty($excludedFileIds)
                ? $manifest->mods
                : array_values(array_filter(
                    $manifest->mods,
                    static fn (ResolvedModEntry $entry) => $entry->sourceFileId === null || !in_array($entry->sourceFileId, $excludedFileIds, true),
                ));

            if (!empty($excludedFileIds)) {
                $job->appendLog(sprintf('Excluding %d mod(s) per your selection.', count($manifest->mods) - count($mods)));
            }

            $fileErrors += $this->installMods($source, $fileRepository, $backupService, $job, $mods);
            $overridesDirs = array_map(
                static fn (string $folder) => $extractDir . '/' . $folder,
                $manifest->overridesFolders,
            );
            $fileErrors += $this->installOverrides($fileRepository, $backupService, $job, $overridesDirs);
            $fileErrors += $this->installRemoteOverrides($source, $fileRepository, $backupService, $job, $manifest->remoteOverrides);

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
            TempDirectory::rrmdir($workdir);
        }
    }

    /**
     * Writes every already-resolved mod entry to the server. For an update,
     * first removes any previously-installed mod jar that's no longer part
     * of the new set (backing it up first, in case of a later
     * uninstall/rollback), then writes the new set - each write is itself
     * backed up if it's overwriting something.
     *
     * A single mod failing to download/write is logged and skipped rather
     * than aborting the whole install; the caller tracks the count.
     *
     * @param ResolvedModEntry[] $mods
     * @return int number of per-mod failures
     */
    private function installMods(
        ModpackSource $source,
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        array $mods,
    ): int {
        $errors = 0;

        $job->appendLog(sprintf('Installing %d mods...', count($mods)));

        $newPaths = array_values(array_filter(array_map(
            static fn (ResolvedModEntry $entry) => $entry->fileName ? 'mods/' . $entry->fileName : null,
            $mods,
        )));

        if ($job->job_type === ModpackInstallJobModel::TYPE_UPDATE) {
            $errors += $this->removeStaleMods($fileRepository, $backupService, $job, $newPaths);
        }

        foreach ($mods as $index => $entry) {
            $downloadUrl = $entry->downloadUrl;
            $fileName = $entry->fileName;

            if (!$downloadUrl || !$fileName) {
                $job->appendLog(sprintf('Skipping mod %s: no direct download URL available.', $entry->displayName));
                continue;
            }

            $tmpPath = sys_get_temp_dir() . '/mpi-' . $job->id . '-' . ($entry->sourceFileId ?? uniqid()) . '.jar';

            try {
                $source->download($downloadUrl, $tmpPath);
                $content = file_get_contents($tmpPath);

                if ($content === false) {
                    throw new \RuntimeException('Downloaded mod file could not be read from disk.');
                }

                if (!FileHashVerifier::matches($entry->sha1, $content)) {
                    $errors++;
                    $job->appendLog(sprintf('Skipping mods/%s: downloaded content does not match the expected checksum.', $fileName));
                    continue;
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
                $job->appendLog(sprintf('Processed %d/%d mods...', $index + 1, count($mods)));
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
     * Copy every file from the modpack's overrides folder(s) onto the
     * server, preserving relative paths (e.g. config/, scripts/,
     * server.properties). Multiple folders (e.g. Modrinth's overrides +
     * server-overrides) are merged into one write per unique relative path
     * first - later folders win on a conflicting path - rather than writing
     * each folder separately, since writing the same path twice in one job
     * would make the second write's "snapshot" capture what the first write
     * just placed instead of the true pre-install content, corrupting undo.
     * Each file's prior content is backed up before being overwritten. A
     * single file failing to back up/write is logged and skipped rather
     * than aborting the whole install.
     *
     * @param string[] $overridesDirs
     * @return int number of per-file failures
     */
    private function installOverrides(
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        array $overridesDirs,
    ): int {
        $sourcePathByRelative = [];

        foreach ($overridesDirs as $overridesDir) {
            if (!is_dir($overridesDir)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($overridesDir, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if ($file->isDir()) {
                    continue;
                }

                $relative = ltrim(str_replace($overridesDir, '', $file->getPathname()), '/');
                $sourcePathByRelative[$relative] = $file->getPathname();
            }
        }

        $errors = 0;
        $count = 0;

        foreach ($sourcePathByRelative as $relative => $absolutePath) {
            try {
                $content = file_get_contents($absolutePath);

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

    /**
     * Downloads and writes each individually-hosted "remote override" entry
     * (e.g. FTB's config/script files, which arrive as their own URL rather
     * than as a file already sitting in an extracted overrides/ folder).
     * Mirrors installMods()'s download-then-write loop, but writes to each
     * entry's own destinationPath as TYPE_OVERRIDE (idempotently reapplied,
     * never diffed/removed like mods are) instead of a hardcoded mods/ path.
     *
     * @param ResolvedModEntry[] $remoteOverrides
     * @return int number of per-file failures
     */
    private function installRemoteOverrides(
        ModpackSource $source,
        DaemonFileRepository $fileRepository,
        FileBackupService $backupService,
        ModpackInstallJobModel $job,
        array $remoteOverrides,
    ): int {
        if (empty($remoteOverrides)) {
            return 0;
        }

        $errors = 0;
        $count = 0;

        foreach ($remoteOverrides as $entry) {
            $downloadUrl = $entry->downloadUrl;
            $relativePath = $entry->destinationPath;

            if (!$downloadUrl || !$relativePath) {
                $job->appendLog(sprintf('Skipping %s: no direct download URL available.', $entry->displayName));
                continue;
            }

            $tmpPath = sys_get_temp_dir() . '/mpi-override-' . $job->id . '-' . ($entry->sourceFileId ?? uniqid()) . '.tmp';

            try {
                $source->download($downloadUrl, $tmpPath);
                $content = file_get_contents($tmpPath);

                if ($content === false) {
                    throw new \RuntimeException('Downloaded file could not be read from disk.');
                }

                if (!FileHashVerifier::matches($entry->sha1, $content)) {
                    $errors++;
                    $job->appendLog(sprintf('Skipping %s: downloaded content does not match the expected checksum.', $relativePath));
                    continue;
                }

                $written = $backupService->snapshotAndWrite($fileRepository, $job, $relativePath, ModpackInstallJobFile::TYPE_OVERRIDE, $content);

                if (!$written) {
                    $errors++;
                    $job->appendLog(sprintf('Skipping %s: could not safely determine what was already there.', $relativePath));
                    continue;
                }

                $count++;
            } catch (Throwable $exception) {
                $errors++;
                $job->appendLog(sprintf('Failed to install %s: %s', $relativePath, $exception->getMessage()));
            } finally {
                @unlink($tmpPath);
            }
        }

        $job->appendLog(sprintf('Installed %d remote override file(s).', $count));

        return $errors;
    }
}
