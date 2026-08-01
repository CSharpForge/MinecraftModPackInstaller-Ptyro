<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJob;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models\ModpackInstallJobFile;

/**
 * Writes or deletes a single file on a server via Wings, but first reads
 * back whatever was already there so a later update/uninstall/rollback can
 * restore it exactly - not just delete what a modpack added. Every
 * write/delete performed here is recorded as a ModpackInstallJobFile row;
 * that ledger is what makes undo possible.
 *
 * NOTE: DaemonFileRepository is a real Pterodactyl core class not vendored
 * in this standalone repo, so the exact shape of a "file not found" failure
 * from getContent() can't be confirmed from source here. This class
 * deliberately avoids referencing any specific Wings/Guzzle exception class
 * name (a wrong guess would be a fatal "class not found" at deploy time)
 * and instead duck-types via getStatusCode() where available, falling back
 * to a message-text check. Verify this against a real server during the
 * Phase 1 deploy checkpoint (see CLAUDE.md deployment loop) with both a
 * pre-existing and a missing file.
 */
class FileBackupService
{
    public function __construct(
        private string $backupStorageRoot,
        private int $maxBackupBytes,
    ) {
    }

    /**
     * Read whatever currently exists at $relativePath (backing it up if
     * present and small enough), then write $newContent in its place.
     * Returns false only when the pre-read itself failed ambiguously -
     * callers must skip the file entirely in that case (log + continue),
     * since writing blind would leave something on the server that can
     * never be undone.
     */
    public function snapshotAndWrite(
        DaemonFileRepository $fileRepository,
        ModpackInstallJob $job,
        string $relativePath,
        string $fileType,
        string $newContent,
    ): bool {
        $read = $this->readExisting($fileRepository, $relativePath);

        if ($read['ambiguous']) {
            return false;
        }

        $backup = $read['existed']
            ? $this->storeBackup($job, $relativePath, $read['content'])
            : ['path' => null, 'skippedReason' => null];

        $fileRepository->putContent($relativePath, $newContent);

        ModpackInstallJobFile::query()->create([
            'modpack_install_job_id' => $job->id,
            'relative_path' => $relativePath,
            'file_type' => $fileType,
            'action' => ModpackInstallJobFile::ACTION_WRITE,
            'existed_before' => $read['existed'],
            'backup_storage_path' => $backup['path'],
            'backup_skipped_reason' => $backup['skippedReason'],
        ]);

        return true;
    }

    /**
     * Back up whatever exists at $relativePath (if anything), then delete
     * it. Used when an update removes a mod that's no longer in the new
     * manifest. A no-op (still recorded as such) when nothing exists there;
     * returns false only on an ambiguous read failure.
     */
    public function snapshotAndDelete(
        DaemonFileRepository $fileRepository,
        ModpackInstallJob $job,
        string $relativePath,
        string $fileType,
    ): bool {
        $read = $this->readExisting($fileRepository, $relativePath);

        if ($read['ambiguous']) {
            return false;
        }

        if (!$read['existed']) {
            return true;
        }

        $backup = $this->storeBackup($job, $relativePath, $read['content']);

        $directory = dirname($relativePath);
        $fileRepository->deleteFiles($directory === '.' ? '/' : $directory, [basename($relativePath)]);

        ModpackInstallJobFile::query()->create([
            'modpack_install_job_id' => $job->id,
            'relative_path' => $relativePath,
            'file_type' => $fileType,
            'action' => ModpackInstallJobFile::ACTION_DELETE,
            'existed_before' => true,
            'backup_storage_path' => $backup['path'],
            'backup_skipped_reason' => $backup['skippedReason'],
        ]);

        return true;
    }

    /**
     * @return array{existed: ?bool, content: ?string, ambiguous: bool}
     */
    private function readExisting(DaemonFileRepository $fileRepository, string $relativePath): array
    {
        try {
            $content = $fileRepository->getContent($relativePath);

            return ['existed' => true, 'content' => $content, 'ambiguous' => false];
        } catch (Throwable $e) {
            if ($this->isNotFound($e)) {
                return ['existed' => false, 'content' => null, 'ambiguous' => false];
            }

            return ['existed' => null, 'content' => null, 'ambiguous' => true];
        }
    }

    private function isNotFound(Throwable $e): bool
    {
        if (method_exists($e, 'getStatusCode') && (int) $e->getStatusCode() === 404) {
            return true;
        }

        return str_contains(strtolower($e->getMessage()), 'not found');
    }

    /**
     * @return array{path: ?string, skippedReason: ?string}
     */
    private function storeBackup(ModpackInstallJob $job, string $relativePath, ?string $content): array
    {
        if ($content === null) {
            return ['path' => null, 'skippedReason' => ModpackInstallJobFile::SKIPPED_READ_FAILED];
        }

        if (strlen($content) > $this->maxBackupBytes) {
            return ['path' => null, 'skippedReason' => ModpackInstallJobFile::SKIPPED_TOO_LARGE];
        }

        $safeRelative = $this->sanitizeRelativePath($relativePath);
        $backupPath = rtrim($this->backupStorageRoot, '/') . '/job-' . $job->id . '/' . $safeRelative;

        @mkdir(dirname($backupPath), 0755, true);
        file_put_contents($backupPath, $content);

        return ['path' => $backupPath, 'skippedReason' => null];
    }

    /**
     * Both mod filenames (from the CurseForge API response) and override
     * paths (from inside a third-party zip) are externally-influenceable -
     * strip path traversal before joining onto the local backup root.
     */
    private function sanitizeRelativePath(string $relativePath): string
    {
        $segments = array_filter(
            explode('/', str_replace('\\', '/', $relativePath)),
            static fn (string $segment) => $segment !== '' && $segment !== '.' && $segment !== '..',
        );

        return implode('/', $segments);
    }
}
