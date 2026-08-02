<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs;

use Throwable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Services\Servers\ReinstallServerService;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob as ModpackInstallJobModel;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallState;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services\JobUndoExecutor;

/**
 * Reverts a server to the state it was in immediately after a specific
 * prior job ($job->target_job_id) by walking the state pointer chain
 * backwards and undoing every job in between (not including the target
 * itself) - see ModpackInstallState/JobUndoExecutor.
 *
 * Unlike UninstallModpackJob, the end state here is still "a modpack is
 * installed", so ReinstallServerService is triggered afterward just like a
 * normal install/update.
 */
class RollbackModpackJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600;
    public int $tries = 1;

    public function __construct(private int $jobId)
    {
    }

    public function handle(
        DaemonFileRepository $fileRepository,
        JobUndoExecutor $undoExecutor,
        ReinstallServerService $reinstallService,
    ): void {
        /** @var ModpackInstallJobModel $job */
        $job = ModpackInstallJobModel::query()->findOrFail($this->jobId);
        $server = $job->server;
        $state = ModpackInstallState::forServer($server);
        $targetJobId = $job->target_job_id;

        try {
            if ($targetJobId === null) {
                throw new \RuntimeException('No rollback target was specified for this job.');
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_INSTALLING]);
            $fileRepository->setServer($server);

            $current = $state->current_job_id;
            $undone = 0;
            $fileErrors = 0;
            $reachedTarget = false;

            while ($current !== null) {
                if ($current === $targetJobId) {
                    $reachedTarget = true;
                    break;
                }

                /** @var ModpackInstallJobModel $currentJob */
                $currentJob = ModpackInstallJobModel::query()->findOrFail($current);
                $job->appendLog(sprintf('Reverting job #%d (%s)...', $currentJob->id, $currentJob->job_type));
                $fileErrors += $undoExecutor->undo($fileRepository, $currentJob);
                $undone++;
                $current = $currentJob->previous_job_id;
            }

            if (!$reachedTarget) {
                throw new \RuntimeException(sprintf(
                    'Target job #%d is not part of this server\'s current install history - it may already be unreachable (e.g. superseded by an earlier rollback).',
                    $targetJobId,
                ));
            }

            $job->appendLog(sprintf('Reverted %d job(s), now matching the state left by job #%d.', $undone, $targetJobId));

            if ($fileErrors > 0) {
                $job->update(['has_file_errors' => true]);
                $job->appendLog(sprintf('Finished with %d file error(s) - see the log above for which files could not be undone.', $fileErrors));
            }

            $job->appendLog('Triggering server reinstall so the egg picks up the restored files...');
            try {
                $reinstallService->handle($server);
            } catch (Throwable $exception) {
                $job->appendLog('Reinstall trigger failed (files were still restored): ' . $exception->getMessage());
            }

            $job->update(['status' => ModpackInstallJobModel::STATUS_COMPLETED]);
            $state->update(['current_job_id' => $targetJobId]);
        } catch (Throwable $exception) {
            $job->update(['status' => ModpackInstallJobModel::STATUS_FAILED]);
            $job->appendLog('Failed: ' . $exception->getMessage());
        }
    }
}
