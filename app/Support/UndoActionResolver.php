<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support;

/**
 * Pure decision logic for undoing a single tracked file change (a
 * ModpackInstallJobFile row) during uninstall/rollback. Framework-free on
 * purpose, same as ModpackManifest, so it's unit testable without booting
 * Pterodactyl/Laravel/Wings.
 *
 * Decision table:
 *   action=write,  existed_before=false                -> delete (it never existed before this job)
 *   action=write,  existed_before=true,  backup present -> restore (write the backup back)
 *   action=write,  existed_before=true,  no backup      -> skip (nothing safe to do, surface why)
 *   action=delete, existed_before=true,  backup present -> restore (recreate what was deleted)
 *   action=delete, existed_before=true,  no backup      -> skip (nothing safe to do, surface why)
 *   action=delete, existed_before=false                 -> skip (nothing was ever there; shouldn't occur)
 */
class UndoActionResolver
{
    public const DECISION_DELETE = 'delete';
    public const DECISION_RESTORE = 'restore';
    public const DECISION_SKIP = 'skip';

    /**
     * @param array{action: string, existed_before: bool, backup_storage_path: ?string, backup_skipped_reason: ?string} $file
     * @return array{decision: string, reason: ?string}
     */
    public static function for(array $file): array
    {
        $action = $file['action'];
        $existedBefore = $file['existed_before'];
        $hasBackup = !empty($file['backup_storage_path']);

        if ($action === 'write' && !$existedBefore) {
            return ['decision' => self::DECISION_DELETE, 'reason' => null];
        }

        if ($action === 'write' && $existedBefore) {
            return $hasBackup
                ? ['decision' => self::DECISION_RESTORE, 'reason' => null]
                : ['decision' => self::DECISION_SKIP, 'reason' => $file['backup_skipped_reason'] ?? 'no_backup'];
        }

        if ($action === 'delete' && $existedBefore) {
            return $hasBackup
                ? ['decision' => self::DECISION_RESTORE, 'reason' => null]
                : ['decision' => self::DECISION_SKIP, 'reason' => $file['backup_skipped_reason'] ?? 'no_backup'];
        }

        // action=delete, existed_before=false - nothing was ever there to undo.
        return ['decision' => self::DECISION_SKIP, 'reason' => 'nothing_to_undo'];
    }
}
