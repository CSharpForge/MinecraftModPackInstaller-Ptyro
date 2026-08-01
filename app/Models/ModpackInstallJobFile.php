<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per file a ModpackInstallJob wrote or deleted on the server -
 * this ledger is what makes update/uninstall/rollback possible, since
 * nothing else records what an install actually touched.
 *
 * @property int $id
 * @property int $modpack_install_job_id
 * @property string $relative_path
 * @property string $file_type
 * @property string $action
 * @property bool $existed_before
 * @property string|null $backup_storage_path
 * @property string|null $backup_skipped_reason
 */
class ModpackInstallJobFile extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_MOD = 'mod';
    public const TYPE_OVERRIDE = 'override';

    public const ACTION_WRITE = 'write';
    public const ACTION_DELETE = 'delete';

    public const SKIPPED_TOO_LARGE = 'too_large';
    public const SKIPPED_READ_FAILED = 'read_failed';

    protected $table = 'modpack_install_job_files';

    protected $fillable = [
        'modpack_install_job_id',
        'relative_path',
        'file_type',
        'action',
        'existed_before',
        'backup_storage_path',
        'backup_skipped_reason',
    ];

    protected $casts = [
        'existed_before' => 'boolean',
    ];

    public function job()
    {
        return $this->belongsTo(ModpackInstallJob::class, 'modpack_install_job_id');
    }
}
