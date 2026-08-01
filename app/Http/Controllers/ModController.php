<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModInstallState;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\InstallSingleModJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\UninstallSingleModJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\CleanupModpackBackupsJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\Concerns\ResolvesServer;

/**
 * Mirrors InstallController's shape for individual mod installs, but a
 * server can have many independent mod slots (one per source+project_id)
 * instead of a single current install - see ModInstallState. history()
 * doubles as "list every mod slot for this server", since that's what the
 * Mods tab's installed-mods list actually needs, not a flat job log.
 */
class ModController extends Controller
{
    use ResolvesServer;

    public function store(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'nullable|string|in:curseforge,modrinth',
            'mod_id' => 'required|string',
            'file_id' => 'required|string',
            'mod_name' => 'nullable|string|max:191',
            'file_name' => 'nullable|string|max:191',
        ]);

        if ($this->hasActiveOperation($server)) {
            return new JsonResponse(['error' => 'install_in_progress'], 409);
        }

        $source = $data['source'] ?? ModpackInstallJob::SOURCE_CURSEFORGE;
        $state = ModInstallState::forServerAndMod($server, $source, $data['mod_id']);

        $job = ModpackInstallJob::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'curseforge_mod_id' => $source === ModpackInstallJob::SOURCE_CURSEFORGE ? (int) $data['mod_id'] : null,
            'curseforge_file_id' => $source === ModpackInstallJob::SOURCE_CURSEFORGE ? (int) $data['file_id'] : null,
            'source' => $source,
            'source_project_id' => $data['mod_id'],
            'source_file_id' => $data['file_id'],
            'modpack_name' => $data['mod_name'] ?? null,
            'file_name' => $data['file_name'] ?? null,
            'status' => ModpackInstallJob::STATUS_PENDING,
            'job_type' => $state->current_job_id ? ModpackInstallJob::TYPE_MOD_UPDATE : ModpackInstallJob::TYPE_MOD_INSTALL,
            'previous_job_id' => $state->current_job_id,
        ]);

        InstallSingleModJob::dispatch($job->id);

        // Opportunistic, low-cost sweep of aged-out local backups - see
        // CleanupModpackBackupsJob for why this isn't a real schedule.
        CleanupModpackBackupsJob::dispatch();

        return new JsonResponse(['id' => $job->id, 'status' => $job->status, 'job_type' => $job->job_type], 202);
    }

    public function uninstall(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'required|string|in:curseforge,modrinth',
            'source_project_id' => 'required|string',
        ]);

        $state = ModInstallState::forServerAndMod($server, $data['source'], $data['source_project_id']);

        if (!$state->current_job_id) {
            return new JsonResponse(['error' => 'nothing_installed'], 409);
        }

        if ($this->hasActiveOperation($server)) {
            return new JsonResponse(['error' => 'install_in_progress'], 409);
        }

        /** @var ModpackInstallJob $currentJob */
        $currentJob = ModpackInstallJob::query()->findOrFail($state->current_job_id);

        $job = ModpackInstallJob::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'curseforge_mod_id' => $currentJob->curseforge_mod_id,
            'curseforge_file_id' => $currentJob->curseforge_file_id,
            'source' => $currentJob->source,
            'source_project_id' => $currentJob->source_project_id,
            'source_file_id' => $currentJob->source_file_id,
            'modpack_name' => $currentJob->modpack_name,
            'file_name' => $currentJob->file_name,
            'status' => ModpackInstallJob::STATUS_PENDING,
            'job_type' => ModpackInstallJob::TYPE_MOD_UNINSTALL,
            'previous_job_id' => $state->current_job_id,
        ]);

        UninstallSingleModJob::dispatch($job->id);

        return new JsonResponse(['id' => $job->id, 'status' => $job->status], 202);
    }

    public function status(Request $request, Server $server, int $jobId): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $job = ModpackInstallJob::query()->where('server_id', $server->id)->findOrFail($jobId);

        return new JsonResponse($this->jobPayload($job));
    }

    public function latest(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'required|string|in:curseforge,modrinth',
            'source_project_id' => 'required|string',
        ]);

        $job = $this->latestJobForSlot($server, $data['source'], $data['source_project_id']);

        if (!$job) {
            return new JsonResponse(null);
        }

        $state = ModInstallState::forServerAndMod($server, $data['source'], $data['source_project_id']);

        return new JsonResponse($this->jobPayload($job) + ['installed' => $state->current_job_id !== null]);
    }

    /**
     * Every mod slot ever created for this server, each with its latest
     * job's status - this is what the Mods tab's installed-mods list reads.
     */
    public function history(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $states = ModInstallState::query()->where('server_id', $server->id)->latest('id')->get();

        $slots = $states->map(function (ModInstallState $state) {
            $job = $this->latestJobForSlot($state->server, $state->source, $state->source_project_id);

            return [
                'source' => $state->source,
                'source_project_id' => $state->source_project_id,
                'installed' => $state->current_job_id !== null,
                'job' => $job ? $this->jobPayload($job) : null,
            ];
        });

        return new JsonResponse(['data' => $slots]);
    }

    private function latestJobForSlot(Server $server, string $source, string $sourceProjectId): ?ModpackInstallJob
    {
        return ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->where('source', $source)
            ->where('source_project_id', $sourceProjectId)
            ->whereIn('job_type', ModpackInstallJob::MOD_OPERATION_TYPES)
            ->latest('id')
            ->first();
    }

    private function jobPayload(ModpackInstallJob $job): array
    {
        return [
            'id' => $job->id,
            'job_type' => $job->job_type,
            'status' => $job->status,
            'modpack_name' => $job->modpack_name,
            'file_name' => $job->file_name,
            'has_file_errors' => $job->has_file_errors,
            'log' => $job->log,
        ];
    }

    private function hasActiveOperation(Server $server): bool
    {
        return ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->whereIn('job_type', ModpackInstallJob::ACTIVE_OPERATION_TYPES)
            ->whereIn('status', [ModpackInstallJob::STATUS_PENDING, ModpackInstallJob::STATUS_DOWNLOADING, ModpackInstallJob::STATUS_INSTALLING])
            ->exists();
    }
}
