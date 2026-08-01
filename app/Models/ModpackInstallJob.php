<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models;

use Pterodactyl\Models\Server;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $server_id
 * @property int $user_id
 * @property int|null $curseforge_mod_id
 * @property int|null $curseforge_file_id
 * @property string $source
 * @property string|null $source_project_id
 * @property string|null $source_file_id
 * @property string|null $modpack_name
 * @property string|null $file_name
 * @property string|null $minecraft_version
 * @property string|null $mod_loader
 * @property array|null $egg_compatibility
 * @property string $status
 * @property string $job_type
 * @property int|null $previous_job_id
 * @property int|null $target_job_id
 * @property array|null $excluded_file_ids
 * @property array|null $preview_result
 * @property bool $has_file_errors
 * @property string|null $log
 */
class ModpackInstallJob extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DOWNLOADING = 'downloading';
    public const STATUS_INSTALLING = 'installing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const TYPE_INSTALL = 'install';
    public const TYPE_UPDATE = 'update';
    public const TYPE_UNINSTALL = 'uninstall';
    public const TYPE_ROLLBACK = 'rollback';
    public const TYPE_PREVIEW = 'preview';

    public const SOURCE_CURSEFORGE = 'curseforge';
    public const SOURCE_MODRINTH = 'modrinth';

    /** Job types that touch server files and must be mutually exclusive per server. */
    public const ACTIVE_OPERATION_TYPES = [
        self::TYPE_INSTALL,
        self::TYPE_UPDATE,
        self::TYPE_UNINSTALL,
        self::TYPE_ROLLBACK,
    ];

    protected $table = 'modpack_install_jobs';

    protected $fillable = [
        'server_id',
        'user_id',
        'curseforge_mod_id',
        'curseforge_file_id',
        'source',
        'source_project_id',
        'source_file_id',
        'modpack_name',
        'file_name',
        'minecraft_version',
        'mod_loader',
        'egg_compatibility',
        'status',
        'job_type',
        'previous_job_id',
        'target_job_id',
        'excluded_file_ids',
        'preview_result',
        'has_file_errors',
        'log',
    ];

    protected $casts = [
        'previous_job_id' => 'integer',
        'target_job_id' => 'integer',
        'excluded_file_ids' => 'array',
        'preview_result' => 'array',
        'egg_compatibility' => 'array',
        'has_file_errors' => 'boolean',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class);
    }

    public function previousJob()
    {
        return $this->belongsTo(self::class, 'previous_job_id');
    }

    public function targetJob()
    {
        return $this->belongsTo(self::class, 'target_job_id');
    }

    public function files()
    {
        return $this->hasMany(ModpackInstallJobFile::class, 'modpack_install_job_id');
    }

    public function appendLog(string $line): void
    {
        $this->log = trim(($this->log ?? '') . "\n" . now()->toDateTimeString() . ' - ' . $line);
        $this->save();
    }
}
