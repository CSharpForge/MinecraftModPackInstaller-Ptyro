<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs;

use ZipArchive;
use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob as ModpackInstallJobModel;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ModpackSourceFactory;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ServerEggInspector;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\EggCompatibilityChecker;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\MemoryAdvisor;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ResolvedModEntry;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\TempDirectory;

/**
 * Downloads a modpack zip just to read its manifest and resolve the real
 * mod names/filenames for every entry, without writing anything to a
 * server. Lets the dashboard show a checklist of mods before the user
 * commits to an install, so they can exclude specific ones
 * (InstallController::store's excluded_file_ids).
 *
 * This is a second full download of the same zip the real install will
 * fetch again - a deliberate tradeoff over a pause/resume install job (which
 * would need a new "awaiting confirmation" status, a handoff of the
 * extracted directory, and cleanup for abandoned confirmations). Modpack
 * zips are a bounded, one-time cost per install action, not a hot path.
 */
class PreviewModpackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(private int $jobId)
    {
    }

    public function handle(BlueprintExtensionLibrary $blueprint): void
    {
        /** @var ModpackInstallJobModel $job */
        $job = ModpackInstallJobModel::query()->findOrFail($this->jobId);
        $server = $job->server;
        $source = ModpackSourceFactory::make($job->source ?: ModpackSourceFactory::default(), $blueprint);
        $workdir = storage_path('app/modpackinstaller/preview-' . $job->id);
        $zipPath = $workdir . '/modpack.zip';
        $extractDir = $workdir . '/extracted';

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
                throw new \RuntimeException('Could not resolve a download URL for this file.');
            }

            $job->appendLog('Downloading modpack to inspect its mod list...');
            $source->download($downloadUrl, $zipPath);

            @mkdir($extractDir, 0755, true);
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Could not open downloaded modpack archive.');
            }
            $zip->extractTo($extractDir);
            $zip->close();

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $manifest = $source->parseManifest($extractDir);
            $job->appendLog(sprintf('Resolved %d mod(s)...', count($manifest->mods)));
            if (!empty($manifest->remoteOverrides)) {
                $job->appendLog(sprintf('This pack also includes %d config/script file(s), applied automatically.', count($manifest->remoteOverrides)));
            }

            $preview = array_map(static fn (ResolvedModEntry $entry) => [
                'projectId' => $entry->sourceProjectId,
                'fileId' => $entry->sourceFileId,
                'fileName' => $entry->fileName,
                'displayName' => $entry->displayName,
            ], $manifest->mods);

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
                'preview_result' => $preview,
                'status' => ModpackInstallJobModel::STATUS_COMPLETED,
            ]);
            $job->appendLog('Preview ready.');
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        } finally {
            TempDirectory::rrmdir($workdir);
        }
    }
}
