<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Support\UndoActionResolver;

class UndoActionResolverTest extends TestCase
{
    private function row(string $action, bool $existedBefore, ?string $backupPath = null, ?string $skippedReason = null): array
    {
        return [
            'action' => $action,
            'existed_before' => $existedBefore,
            'backup_storage_path' => $backupPath,
            'backup_skipped_reason' => $skippedReason,
        ];
    }

    public function test_a_newly_created_write_is_deleted(): void
    {
        $decision = UndoActionResolver::for($this->row('write', false));

        $this->assertSame(UndoActionResolver::DECISION_DELETE, $decision['decision']);
        $this->assertNull($decision['reason']);
    }

    public function test_an_overwrite_with_a_backup_is_restored(): void
    {
        $decision = UndoActionResolver::for($this->row('write', true, '/backups/job-1/server.properties'));

        $this->assertSame(UndoActionResolver::DECISION_RESTORE, $decision['decision']);
    }

    public function test_an_overwrite_without_a_backup_is_skipped_with_the_recorded_reason(): void
    {
        $decision = UndoActionResolver::for($this->row('write', true, null, 'too_large'));

        $this->assertSame(UndoActionResolver::DECISION_SKIP, $decision['decision']);
        $this->assertSame('too_large', $decision['reason']);
    }

    public function test_a_deletion_with_a_backup_is_restored(): void
    {
        $decision = UndoActionResolver::for($this->row('delete', true, '/backups/job-2/mods/old.jar'));

        $this->assertSame(UndoActionResolver::DECISION_RESTORE, $decision['decision']);
    }

    public function test_a_deletion_without_a_backup_is_skipped_with_the_recorded_reason(): void
    {
        $decision = UndoActionResolver::for($this->row('delete', true, null, 'read_failed'));

        $this->assertSame(UndoActionResolver::DECISION_SKIP, $decision['decision']);
        $this->assertSame('read_failed', $decision['reason']);
    }

    public function test_a_delete_record_for_a_path_that_never_existed_is_skipped(): void
    {
        $decision = UndoActionResolver::for($this->row('delete', false));

        $this->assertSame(UndoActionResolver::DECISION_SKIP, $decision['decision']);
        $this->assertSame('nothing_to_undo', $decision['reason']);
    }

    public function test_skip_reason_defaults_when_none_was_recorded(): void
    {
        $decision = UndoActionResolver::for($this->row('write', true, null, null));

        $this->assertSame(UndoActionResolver::DECISION_SKIP, $decision['decision']);
        $this->assertSame('no_backup', $decision['reason']);
    }
}
