<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallState;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\InstallModpackJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\CleanupModpackBackupsJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\PreviewModpackJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\UninstallModpackJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\RollbackModpackJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\Concerns\ResolvesServer;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

class InstallController extends Controller
{
    use ResolvesServer;

    public function __construct(private BlueprintExtensionLibrary $blueprint)
    {
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'nullable|string|in:' . implode(',', ModpackInstallJob::SOURCES),
            'mod_id' => $this->modIdRules($request),
            'file_id' => 'required|string',
            'modpack_name' => 'nullable|string|max:191',
            'file_name' => 'nullable|string|max:191',
            'excluded_file_ids' => 'nullable|array',
            'excluded_file_ids.*' => 'string',
        ]);

        $source = $data['source'] ?? ModpackInstallJob::SOURCE_CURSEFORGE;

        if ($source === ModpackInstallJob::SOURCE_DIRECT_URL && !$this->directUrlEnabled()) {
            return new JsonResponse(['error' => 'direct_url_disabled'], 409);
        }

        if ($this->hasActiveOperation($server)) {
            return new JsonResponse(['error' => 'install_in_progress'], 409);
        }

        $state = ModpackInstallState::forServer($server);

        $job = ModpackInstallJob::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'curseforge_mod_id' => $source === ModpackInstallJob::SOURCE_CURSEFORGE ? (int) $data['mod_id'] : null,
            'curseforge_file_id' => $source === ModpackInstallJob::SOURCE_CURSEFORGE ? (int) $data['file_id'] : null,
            'source' => $source,
            'source_project_id' => $data['mod_id'],
            'source_file_id' => $data['file_id'],
            'modpack_name' => $data['modpack_name'] ?? null,
            'file_name' => $data['file_name'] ?? null,
            'status' => ModpackInstallJob::STATUS_PENDING,
            'job_type' => $state->current_job_id ? ModpackInstallJob::TYPE_UPDATE : ModpackInstallJob::TYPE_INSTALL,
            'previous_job_id' => $state->current_job_id,
            'excluded_file_ids' => $data['excluded_file_ids'] ?? null,
        ]);

        InstallModpackJob::dispatch($job->id);

        // Opportunistic, low-cost sweep of aged-out local backups - see
        // CleanupModpackBackupsJob for why this isn't a real schedule.
        CleanupModpackBackupsJob::dispatch();

        return new JsonResponse(['id' => $job->id, 'status' => $job->status, 'job_type' => $job->job_type], 202);
    }

    public function preview(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'nullable|string|in:' . implode(',', ModpackInstallJob::SOURCES),
            'mod_id' => $this->modIdRules($request),
            'file_id' => 'required|string',
            'modpack_name' => 'nullable|string|max:191',
            'file_name' => 'nullable|string|max:191',
        ]);

        $source = $data['source'] ?? ModpackInstallJob::SOURCE_CURSEFORGE;

        if ($source === ModpackInstallJob::SOURCE_DIRECT_URL && !$this->directUrlEnabled()) {
            return new JsonResponse(['error' => 'direct_url_disabled'], 409);
        }

        $job = ModpackInstallJob::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'curseforge_mod_id' => $source === ModpackInstallJob::SOURCE_CURSEFORGE ? (int) $data['mod_id'] : null,
            'curseforge_file_id' => $source === ModpackInstallJob::SOURCE_CURSEFORGE ? (int) $data['file_id'] : null,
            'source' => $source,
            'source_project_id' => $data['mod_id'],
            'source_file_id' => $data['file_id'],
            'modpack_name' => $data['modpack_name'] ?? null,
            'file_name' => $data['file_name'] ?? null,
            'status' => ModpackInstallJob::STATUS_PENDING,
            'job_type' => ModpackInstallJob::TYPE_PREVIEW,
        ]);

        PreviewModpackJob::dispatch($job->id);

        return new JsonResponse(['id' => $job->id, 'status' => $job->status], 202);
    }

    public function uninstall(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $state = ModpackInstallState::forServer($server);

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
            'job_type' => ModpackInstallJob::TYPE_UNINSTALL,
            'previous_job_id' => $state->current_job_id,
        ]);

        UninstallModpackJob::dispatch($job->id);

        return new JsonResponse(['id' => $job->id, 'status' => $job->status], 202);
    }

    public function rollback(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'target_job_id' => 'required|integer',
        ]);

        if ($this->hasActiveOperation($server)) {
            return new JsonResponse(['error' => 'install_in_progress'], 409);
        }

        /** @var ModpackInstallJob|null $target */
        $target = ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->where('status', ModpackInstallJob::STATUS_COMPLETED)
            ->whereIn('job_type', ModpackInstallJob::ACTIVE_OPERATION_TYPES)
            ->find($data['target_job_id']);

        $state = ModpackInstallState::forServer($server);

        if (!$target || !$this->isReachableFromCurrent($state, $target->id)) {
            return new JsonResponse(['error' => 'invalid_rollback_target'], 422);
        }

        $job = ModpackInstallJob::query()->create([
            'server_id' => $server->id,
            'user_id' => $request->user()->id,
            'curseforge_mod_id' => $target->curseforge_mod_id,
            'curseforge_file_id' => $target->curseforge_file_id,
            'source' => $target->source,
            'source_project_id' => $target->source_project_id,
            'source_file_id' => $target->source_file_id,
            'modpack_name' => $target->modpack_name,
            'file_name' => $target->file_name,
            'status' => ModpackInstallJob::STATUS_PENDING,
            'job_type' => ModpackInstallJob::TYPE_ROLLBACK,
            'previous_job_id' => $state->current_job_id,
            'target_job_id' => $target->id,
        ]);

        RollbackModpackJob::dispatch($job->id);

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

        $job = ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->where('job_type', '!=', ModpackInstallJob::TYPE_PREVIEW)
            ->whereNotIn('job_type', ModpackInstallJob::MOD_OPERATION_TYPES)
            ->latest('id')
            ->first();

        if (!$job) {
            return new JsonResponse(null);
        }

        $state = ModpackInstallState::forServer($server);

        return new JsonResponse($this->jobPayload($job) + ['installed' => $state->current_job_id !== null]);
    }

    public function history(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $jobs = ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->where('job_type', '!=', ModpackInstallJob::TYPE_PREVIEW)
            ->whereNotIn('job_type', ModpackInstallJob::MOD_OPERATION_TYPES)
            ->latest('id')
            ->paginate(20);

        return new JsonResponse([
            'data' => collect($jobs->items())->map(fn (ModpackInstallJob $job) => [
                'id' => $job->id,
                'job_type' => $job->job_type,
                'target_job_id' => $job->target_job_id,
                'status' => $job->status,
                'modpack_name' => $job->modpack_name,
                'file_name' => $job->file_name,
                'minecraft_version' => $job->minecraft_version,
                'mod_loader' => $job->mod_loader,
                'egg_compatibility' => $job->egg_compatibility,
                'has_file_errors' => $job->has_file_errors,
                'created_at' => $job->created_at,
            ]),
            'meta' => [
                'current_page' => $jobs->currentPage(),
                'last_page' => $jobs->lastPage(),
                'total' => $jobs->total(),
            ],
        ]);
    }

    private function jobPayload(ModpackInstallJob $job): array
    {
        return [
            'id' => $job->id,
            'job_type' => $job->job_type,
            'target_job_id' => $job->target_job_id,
            'status' => $job->status,
            'modpack_name' => $job->modpack_name,
            'file_name' => $job->file_name,
            'minecraft_version' => $job->minecraft_version,
            'mod_loader' => $job->mod_loader,
            'egg_compatibility' => $job->egg_compatibility,
            'has_file_errors' => $job->has_file_errors,
            'preview_result' => $job->preview_result,
            'log' => $job->log,
        ];
    }

    /**
     * mod_id doubles as "the pasted URL" for direct_url - add a format check
     * on top of the plain required|string every other source uses.
     *
     * @return string[]
     */
    private function modIdRules(Request $request): array
    {
        $source = $request->input('source') ?: ModpackInstallJob::SOURCE_CURSEFORGE;

        return $source === ModpackInstallJob::SOURCE_DIRECT_URL
            ? ['required', 'string', 'url']
            : ['required', 'string'];
    }

    /**
     * Direct URL defaults OFF (unlike every other source) - fetching a URL
     * the user, not an admin-configured API, supplies is a real SSRF surface
     * (see UrlSafetyChecker), so an admin must opt in explicitly.
     */
    private function directUrlEnabled(): bool
    {
        return $this->blueprint->dbGet('modpackinstaller', 'config:direct_url_enabled', '0') !== '0';
    }

    private function hasActiveOperation(Server $server): bool
    {
        return ModpackInstallJob::query()
            ->where('server_id', $server->id)
            ->whereIn('job_type', ModpackInstallJob::ACTIVE_OPERATION_TYPES)
            ->whereIn('status', [ModpackInstallJob::STATUS_PENDING, ModpackInstallJob::STATUS_DOWNLOADING, ModpackInstallJob::STATUS_INSTALLING])
            ->exists();
    }

    private function isReachableFromCurrent(ModpackInstallState $state, int $targetJobId): bool
    {
        $current = $state->current_job_id;

        while ($current !== null) {
            if ($current === $targetJobId) {
                return true;
            }

            $job = ModpackInstallJob::query()->find($current);

            if (!$job) {
                return false;
            }

            $current = $job->previous_job_id;
        }

        return false;
    }
}
