<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\InstallModpackJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\Concerns\ResolvesServer;

class InstallController extends Controller
{
    use ResolvesServer;

    public function store(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'mod_id' => 'required|integer',
            'file_id' => 'required|integer',
            'modpack_name' => 'nullable|string|max:191',
            'file_name' => 'nullable|string|max:191',
        ]);

        if (
            ModpackInstallJob::query()
                ->where('server_id', $server->id)
                ->whereIn('status', [ModpackInstallJob::STATUS_PENDING, ModpackInstallJob::STATUS_DOWNLOADING, ModpackInstallJob::STATUS_INSTALLING])
                ->exists()
        ) {
            return new JsonResponse(['error' => 'install_in_progress'], 409);
        }

        $job = ModpackInstallJob::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'curseforge_mod_id' => $data['mod_id'],
            'curseforge_file_id' => $data['file_id'],
            'modpack_name' => $data['modpack_name'] ?? null,
            'file_name' => $data['file_name'] ?? null,
            'status' => ModpackInstallJob::STATUS_PENDING,
        ]);

        InstallModpackJob::dispatch($job->id);

        return new JsonResponse(['id' => $job->id, 'status' => $job->status], 202);
    }

    public function status(Request $request, Server $server, int $jobId): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $job = ModpackInstallJob::query()->where('server_id', $server->id)->findOrFail($jobId);

        return new JsonResponse([
            'id' => $job->id,
            'status' => $job->status,
            'modpack_name' => $job->modpack_name,
            'file_name' => $job->file_name,
            'minecraft_version' => $job->minecraft_version,
            'mod_loader' => $job->mod_loader,
            'log' => $job->log,
        ]);
    }

    public function latest(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $job = ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->latest('id')
            ->first();

        if (!$job) {
            return new JsonResponse(null);
        }

        return new JsonResponse([
            'id' => $job->id,
            'status' => $job->status,
            'modpack_name' => $job->modpack_name,
            'file_name' => $job->file_name,
            'minecraft_version' => $job->minecraft_version,
            'mod_loader' => $job->mod_loader,
            'log' => $job->log,
        ]);
    }
}
