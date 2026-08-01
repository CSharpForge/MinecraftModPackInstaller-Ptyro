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
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\CurseForgeClient;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModpackManifest;

class InstallModpackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
    public int $tries = 1;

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

            $job->update([
                'minecraft_version' => $manifest->minecraftVersion,
                'mod_loader' => $manifest->modLoader,
            ]);
            $job->appendLog(sprintf(
                'Modpack targets Minecraft %s / %s. Verify your server egg is compatible.',
                $manifest->minecraftVersion ?? 'unknown',
                $manifest->modLoader ?? 'unknown loader'
            ));

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $fileRepository->setServer($server);

            $this->installMods($client, $fileRepository, $job, $manifest->modFileIds);
            $this->installOverrides($fileRepository, $job, $extractDir . '/' . $manifest->overridesFolder);

            $job->appendLog('Triggering server reinstall so the egg picks up the new files...');
            try {
                $reinstallService->handle($server);
            } catch (Throwable $exception) {
                $job->appendLog('Reinstall trigger failed (files were still installed): ' . $exception->getMessage());
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_COMPLETED]);
            $job->appendLog('Modpack install complete.');
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        } finally {
            $this->rrmdir($workdir);
        }
    }

    /**
     * Resolve every mod referenced by the manifest via CurseForge's bulk
     * files endpoint, download each one, and write it to the server's
     * /mods directory over the Wings daemon.
     */
    private function installMods(CurseForgeClient $client, DaemonFileRepository $fileRepository, ModpackInstallJobModel $job, array $fileIds): void
    {
        $resolved = $client->getFiles($fileIds);

        $job->appendLog(sprintf('Installing %d mods...', count($resolved)));

        foreach ($resolved as $index => $modFile) {
            $downloadUrl = $modFile['downloadUrl'] ?? null;
            $fileName = $modFile['fileName'] ?? null;

            if (!$downloadUrl || !$fileName) {
                $job->appendLog(sprintf('Skipping mod %s: no direct download URL available.', $modFile['displayName'] ?? $modFile['id'] ?? 'unknown'));
                continue;
            }

            $tmpPath = sys_get_temp_dir() . '/mpi-' . $job->id . '-' . $modFile['id'] . '.jar';
            $client->download($downloadUrl, $tmpPath);
            $fileRepository->putContent('mods/' . $fileName, file_get_contents($tmpPath));
            @unlink($tmpPath);

            if (($index + 1) % 10 === 0) {
                $job->appendLog(sprintf('Installed %d/%d mods...', $index + 1, count($resolved)));
            }
        }
    }

    /**
     * Copy every file from the modpack's overrides/ folder onto the server,
     * preserving relative paths (e.g. config/, scripts/, server.properties).
     */
    private function installOverrides(DaemonFileRepository $fileRepository, ModpackInstallJobModel $job, string $overridesDir): void
    {
        if (!is_dir($overridesDir)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($overridesDir, \FilesystemIterator::SKIP_DOTS)
        );

        $count = 0;
        foreach ($files as $file) {
            if ($file->isDir()) {
                continue;
            }

            $relative = ltrim(str_replace($overridesDir, '', $file->getPathname()), '/');
            $fileRepository->putContent($relative, file_get_contents($file->getPathname()));
            $count++;
        }

        $job->appendLog(sprintf('Installed %d override file(s).', $count));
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
