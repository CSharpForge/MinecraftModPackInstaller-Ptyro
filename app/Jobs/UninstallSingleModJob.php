<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs;

use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob as ModpackInstallJobModel;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModInstallState;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\JobUndoExecutor;

/**
 * Reverts one independently-installed mod back to "not installed" by
 * walking that mod slot's ModInstallState pointer chain backwards and
 * undoing every job's recorded file changes - identical in spirit to
 * UninstallModpackJob, just scoped to a single mod slot (server + source +
 * source_project_id) instead of the whole server. Reuses JobUndoExecutor
 * unchanged, since it operates per-job regardless of job_type.
 */
class UninstallSingleModJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;
    public int $tries = 1;

    public function __construct(private int $jobId)
    {
    }

    public function handle(DaemonFileRepository $fileRepository, JobUndoExecutor $undoExecutor): void
    {
        /** @var ModpackInstallJobModel $job */
        $job = ModpackInstallJobModel::query()->findOrFail($this->jobId);
        $server = $job->server;
        $state = ModInstallState::forServerAndMod($server, $job->source, $job->source_project_id);

        try {
            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $fileRepository->setServer($server);

            $current = $state->current_job_id;
            $undone = 0;
            $fileErrors = 0;

            while ($current !== null) {
                /** @var ModpackInstallJobModel $currentJob */
                $currentJob = ModpackInstallJobModel::query()->findOrFail($current);
                $job->appendLog(sprintf('Reverting job #%d (%s)...', $currentJob->id, $currentJob->job_type));
                $fileErrors += $undoExecutor->undo($fileRepository, $currentJob);
                $undone++;
                $current = $currentJob->previous_job_id;
            }

            $job->appendLog(sprintf('Reverted %d job(s). This mod should be fully removed.', $undone));

            if ($fileErrors > 0) {
                $job->update(['has_file_errors' => true]);
                $job->appendLog(sprintf('Finished with %d file error(s) - see the log above for which files could not be undone.', $fileErrors));
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_COMPLETED]);

            $state->update(['current_job_id' => null]);
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        }
    }
}
