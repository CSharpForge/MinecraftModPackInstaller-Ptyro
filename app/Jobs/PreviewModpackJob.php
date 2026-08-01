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
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\CurseForgeClient;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\ServerEggInspector;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\EggCompatibilityChecker;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\ModpackManifest;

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
        $client = new CurseForgeClient($blueprint->dbGet('modpackinstaller', 'config:curseforge_api_key'));
        $workdir = storage_path('app/modpackinstaller/preview-' . $job->id);
        $zipPath = $workdir . '/modpack.zip';

        try {
            @mkdir($workdir, 0755, true);

            $job->update(['status' => ModpackInstallJobModel::STATUS_DOWNLOADING]);
            $job->appendLog('Resolving modpack file from CurseForge...');

            $file = $client->getFile($job->curseforge_mod_id, $job->curseforge_file_id);
            $downloadUrl = $file['downloadUrl'] ?? null;

            if (!$downloadUrl) {
                throw new \RuntimeException('CurseForge did not provide a download URL for this file.');
            }

            $job->appendLog('Downloading modpack to inspect its mod list...');
            $client->download($downloadUrl, $zipPath);

            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Could not open downloaded modpack archive.');
            }

            $manifestJson = $zip->getFromName('manifest.json');
            $zip->close();

            if ($manifestJson === false) {
                throw new \RuntimeException('This file does not contain a valid CurseForge modpack manifest.json.');
            }

            $manifest = ModpackManifest::fromJson($manifestJson);

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $job->appendLog(sprintf('Resolving %d mod(s) from CurseForge...', count($manifest->entries)));

            $resolved = $client->getFiles($manifest->modFileIds);
            $byFileId = [];
            foreach ($resolved as $modFile) {
                if (isset($modFile['id'])) {
                    $byFileId[(int) $modFile['id']] = $modFile;
                }
            }

            $preview = array_map(static function (array $entry) use ($byFileId) {
                $modFile = $byFileId[$entry['fileId']] ?? null;

                return [
                    'projectId' => $entry['projectId'],
                    'fileId' => $entry['fileId'],
                    'fileName' => $modFile['fileName'] ?? null,
                    'displayName' => $modFile['displayName'] ?? ('File #' . $entry['fileId']),
                ];
            }, $manifest->entries);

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
                'preview_result' => $preview,
                'status' => ModpackInstallJobModel::STATUS_COMPLETED,
            ]);
            $job->appendLog('Preview ready.');
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        } finally {
            @unlink($zipPath);
            @rmdir($workdir);
        }
    }
}
