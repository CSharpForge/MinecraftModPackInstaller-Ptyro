<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\UndoActionResolver;

/**
 * Reverts one job's recorded file changes (delete what it created, restore
 * what it overwrote/removed) against a server over Wings. Used by both
 * UninstallModpackJob and RollbackModpackJob, which each replay a chain of
 * jobs in reverse via this executor - see the state-pointer model described
 * on ModpackInstallState.
 */
class JobUndoExecutor
{
    public function undo(DaemonFileRepository $fileRepository, ModpackInstallJob $job): void
    {
        // Undo in reverse creation order: if the same path was touched twice
        // by this job (shouldn't normally happen, but isn't guaranteed not
        // to), the most recent record should win.
        $files = $job->files()->orderByDesc('id')->get();

        foreach ($files as $file) {
            $decision = UndoActionResolver::for([
                'action' => $file->action,
                'existed_before' => $file->existed_before,
                'backup_storage_path' => $file->backup_storage_path,
                'backup_skipped_reason' => $file->backup_skipped_reason,
            ]);

            try {
                match ($decision['decision']) {
                    UndoActionResolver::DECISION_DELETE => $this->delete($fileRepository, $file->relative_path),
                    UndoActionResolver::DECISION_RESTORE => $this->restore($fileRepository, $file->relative_path, $file->backup_storage_path),
                    default => null,
                };

                if ($decision['decision'] === UndoActionResolver::DECISION_SKIP) {
                    $job->appendLog(sprintf('Skipped undoing %s (%s).', $file->relative_path, $decision['reason']));
                }
            } catch (Throwable $e) {
                $job->appendLog(sprintf('Failed to undo %s: %s', $file->relative_path, $e->getMessage()));
            }
        }
    }

    private function delete(DaemonFileRepository $fileRepository, string $relativePath): void
    {
        $directory = dirname($relativePath);
        $fileRepository->deleteFiles($directory === '.' ? '/' : $directory, [basename($relativePath)]);
    }

    private function restore(DaemonFileRepository $fileRepository, string $relativePath, string $backupStoragePath): void
    {
        $content = file_get_contents($backupStoragePath);

        if ($content === false) {
            throw new \RuntimeException('Backup file is missing on disk: ' . $backupStoragePath);
        }

        $fileRepository->putContent($relativePath, $content);
    }
}
