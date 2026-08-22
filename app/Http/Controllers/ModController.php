<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Models\ModInstallState;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Jobs\InstallSingleModJob;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Jobs\UninstallSingleModJob;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Jobs\CleanupModpackBackupsJob;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\ModpackSourceFactory;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\Contracts\DependencyResolvingSource;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support\ResolvedDependency;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\Concerns\ResolvesServer;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

/**
 * Mirrors InstallController's shape for individual mod installs, but a
 * server can have many independent mod slots (one per source+project_id)
 * instead of a single current install - see ModInstallState. history()
 * doubles as "list every mod slot for this server", since that's what the
 * Mods tab's installed-mods list actually needs, not a flat job log.
 *
 * Note FTB has no per-mod search/lookup (it's packs-only), so it never
 * appears here as a source in practice - only curseforge/modrinth/direct_url
 * are actually reachable from the Mods tab, though validation allows all
 * SOURCES for consistency with InstallController.
 */
class ModController extends Controller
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
            'mod_name' => 'nullable|string|max:191',
            'file_name' => 'nullable|string|max:191',
        ]);

        $source = $data['source'] ?? ModpackInstallJob::SOURCE_CURSEFORGE;

        if ($source === ModpackInstallJob::SOURCE_DIRECT_URL && !$this->directUrlEnabled()) {
            return new JsonResponse(['error' => 'direct_url_disabled'], 409);
        }

        if ($source === ModpackInstallJob::SOURCE_UPLOAD && !$this->uploadEnabled()) {
            return new JsonResponse(['error' => 'upload_disabled'], 409);
        }

        if ($this->hasActiveOperation($server)) {
            return new JsonResponse(['error' => 'install_in_progress'], 409);
        }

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

    /**
     * Resolves a single mod file's own declared dependencies (required and
     * optional) into concrete installable file references, so the Mods tab
     * can offer to install them alongside the mod the user actually picked.
     * Read-only - no job/DB row, resolved fresh on each call. Only
     * curseforge/modrinth carry per-mod dependency metadata; FTB isn't
     * offered on this tab at all and Direct URL has no platform metadata to
     * resolve from, so both simply return an empty list here.
     */
    public function dependencies(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'required|string|in:' . implode(',', [ModpackInstallJob::SOURCE_CURSEFORGE, ModpackInstallJob::SOURCE_MODRINTH]),
            'mod_id' => 'required|string',
            'file_id' => 'required|string',
            'game_versions' => 'nullable|array',
            'game_versions.*' => 'string',
        ]);

        $source = ModpackSourceFactory::make($data['source'], $this->blueprint);

        if (!$source instanceof DependencyResolvingSource) {
            return new JsonResponse(['data' => []]);
        }

        $dependencies = $source->resolveDependencies(
            ['project_id' => $data['mod_id'], 'file_id' => $data['file_id']],
            $data['game_versions'] ?? [],
        );

        return new JsonResponse(['data' => array_map(self::dependencyPayload(...), $dependencies)]);
    }

    public function uninstall(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        $data = $request->validate([
            'source' => 'required|string|in:' . implode(',', ModpackInstallJob::SOURCES),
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
            'source' => 'required|string|in:' . implode(',', ModpackInstallJob::SOURCES),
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

    private static function dependencyPayload(ResolvedDependency $dependency): array
    {
        return [
            'source_project_id' => $dependency->sourceProjectId,
            'source_file_id' => $dependency->sourceFileId,
            'display_name' => $dependency->displayName,
            'file_name' => $dependency->fileName,
            'required' => $dependency->required,
            'version_verified' => $dependency->versionVerified,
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
        return $this->blueprint->dbGet('mcmodpack', 'config:direct_url_enabled', '0') !== '0';
    }

    /** No SSRF surface (unlike Direct URL), so this defaults on - see UploadController. */
    private function uploadEnabled(): bool
    {
        return $this->blueprint->dbGet('mcmodpack', 'config:upload_enabled', '1') !== '0';
    }
}
