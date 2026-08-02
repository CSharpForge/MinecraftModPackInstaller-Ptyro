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
 * NOTE: confirmed live against this deployment's Wings (2026-08-01) that
 * getContent()/getDirectory() both return a generic HTTP 500 - never 404 -
 * for a path that doesn't exist, with no "not found" text in the message.
 * There is no stat/exists endpoint, so existence is instead determined by
 * walking the path from root via getDirectory() and looking for positive
 * evidence (the segment actually listed) rather than inferring "missing"
 * from any failed call - see resolveExistence().
 */
class FileBackupService
{
    /** @var array<string, array{listing: ?array, ambiguous: bool, error: ?string}> */
    private array $directoryListingCache = [];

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
            $job->appendLog(sprintf('Could not confirm whether %s already existed: %s', $relativePath, $read['error'] ?? 'unknown error'));

            return false;
        }

        $backup = $read['existed']
            ? $this->storeBackup($job, $relativePath, $read['content'])
            : ['path' => null, 'skippedReason' => null];

        $fileRepository->putContent($relativePath, $newContent);
        $this->markCachedAsPresent($relativePath);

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
            $job->appendLog(sprintf('Could not confirm whether %s already existed: %s', $relativePath, $read['error'] ?? 'unknown error'));

            return false;
        }

        if (!$read['existed']) {
            return true;
        }

        $backup = $this->storeBackup($job, $relativePath, $read['content']);

        $directory = dirname($relativePath);
        $fileRepository->deleteFiles($directory === '.' ? '/' : $directory, [basename($relativePath)]);
        $this->markCachedAsAbsent($relativePath);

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
     * @return array{existed: ?bool, content: ?string, ambiguous: bool, error: ?string}
     */
    private function readExisting(DaemonFileRepository $fileRepository, string $relativePath): array
    {
        $existence = $this->resolveExistence($fileRepository, $relativePath);

        if ($existence['ambiguous']) {
            return ['existed' => null, 'content' => null, 'ambiguous' => true, 'error' => $existence['error']];
        }

        if (!$existence['existed']) {
            return ['existed' => false, 'content' => null, 'ambiguous' => false, 'error' => null];
        }

        try {
            $content = $fileRepository->getContent($relativePath);

            return ['existed' => true, 'content' => $content, 'ambiguous' => false, 'error' => null];
        } catch (Throwable $e) {
            // Just confirmed present via a directory listing, yet the content
            // fetch itself failed - a genuine error, not a "missing" signal.
            return ['existed' => null, 'content' => null, 'ambiguous' => true, 'error' => sprintf('%s: %s', get_class($e), $e->getMessage())];
        }
    }

    /**
     * Determines whether $relativePath exists by walking it from root via
     * getDirectory(), only ever concluding "missing" from a *successful*
     * listing that doesn't contain the next segment - never from a failed
     * call, since getContent()/getDirectory() both return an indistinguishable
     * generic error for both "doesn't exist" and a real daemon failure on
     * this Wings version (confirmed live, see class docblock).
     *
     * @return array{existed: ?bool, ambiguous: bool, error: ?string}
     */
    private function resolveExistence(DaemonFileRepository $fileRepository, string $relativePath): array
    {
        $segments = array_values(array_filter(
            explode('/', str_replace('\\', '/', $relativePath)),
            static fn (string $segment) => $segment !== '' && $segment !== '.',
        ));

        $current = '/';

        foreach ($segments as $index => $segment) {
            $isLast = $index === count($segments) - 1;

            $dir = $this->listDirectoryCached($fileRepository, $current);

            if ($dir['ambiguous']) {
                return ['existed' => null, 'ambiguous' => true, 'error' => $dir['error']];
            }

            $entry = null;
            foreach ($dir['listing'] as $item) {
                if (($item['name'] ?? null) === $segment) {
                    $entry = $item;
                    break;
                }
            }

            if ($entry === null) {
                return ['existed' => false, 'ambiguous' => false, 'error' => null];
            }

            if ($isLast) {
                return ['existed' => true, 'ambiguous' => false, 'error' => null];
            }

            if (empty($entry['directory'])) {
                // A non-final segment resolved to a file, not a directory -
                // nothing can exist underneath it.
                return ['existed' => false, 'ambiguous' => false, 'error' => null];
            }

            $current = rtrim($current, '/') . '/' . $segment;
        }

        // Zero segments (empty/root path) - treated as existing, matching
        // getDirectory('/') always succeeding when the connection is healthy.
        return ['existed' => true, 'ambiguous' => false, 'error' => null];
    }

    /**
     * @return array{listing: ?array, ambiguous: bool, error: ?string}
     */
    private function listDirectoryCached(DaemonFileRepository $fileRepository, string $directory): array
    {
        $key = $directory === '' ? '/' : $directory;

        if (array_key_exists($key, $this->directoryListingCache)) {
            return $this->directoryListingCache[$key];
        }

        try {
            $listing = $fileRepository->getDirectory($key);
            $result = ['listing' => $listing, 'ambiguous' => false, 'error' => null];
        } catch (Throwable $e) {
            $result = ['listing' => null, 'ambiguous' => true, 'error' => sprintf('%s: %s', get_class($e), $e->getMessage())];
        }

        $this->directoryListingCache[$key] = $result;

        return $result;
    }

    /**
     * Keeps an already-cached parent-directory listing in sync with a write
     * this job itself just performed, so a later existence check for the
     * same path within this job (or a sibling check after this one) doesn't
     * see stale pre-write data. A directory that was never cached (the
     * common case, since paths are unique per job) is left untouched - it
     * will simply be listed fresh, with this write already reflected, the
     * first time something actually needs it.
     */
    private function markCachedAsPresent(string $relativePath): void
    {
        $dir = $this->normalizeDirname($relativePath);

        if (!isset($this->directoryListingCache[$dir]) || $this->directoryListingCache[$dir]['ambiguous']) {
            return;
        }

        $name = basename($relativePath);
        $listing = $this->directoryListingCache[$dir]['listing'];

        foreach ($listing as &$item) {
            if (($item['name'] ?? null) === $name) {
                $item['directory'] = false;

                $this->directoryListingCache[$dir]['listing'] = $listing;

                return;
            }
        }
        unset($item);

        $listing[] = ['name' => $name, 'directory' => false, 'file' => true];
        $this->directoryListingCache[$dir]['listing'] = $listing;
    }

    private function markCachedAsAbsent(string $relativePath): void
    {
        $dir = $this->normalizeDirname($relativePath);

        if (!isset($this->directoryListingCache[$dir]) || $this->directoryListingCache[$dir]['ambiguous']) {
            return;
        }

        $name = basename($relativePath);

        $this->directoryListingCache[$dir]['listing'] = array_values(array_filter(
            $this->directoryListingCache[$dir]['listing'],
            static fn (array $item) => ($item['name'] ?? null) !== $name,
        ));
    }

    private function normalizeDirname(string $relativePath): string
    {
        $dir = dirname($relativePath);

        return $dir === '.' ? '/' : '/' . trim($dir, '/');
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
