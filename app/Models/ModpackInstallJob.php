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

    /** Individual mod (not modpack) operations - see ModInstallState/InstallSingleModJob/UninstallSingleModJob. */
    public const TYPE_MOD_INSTALL = 'mod_install';
    public const TYPE_MOD_UPDATE = 'mod_update';
    public const TYPE_MOD_UNINSTALL = 'mod_uninstall';

    public const SOURCE_CURSEFORGE = 'curseforge';
    public const SOURCE_MODRINTH = 'modrinth';
    public const SOURCE_FTB = 'ftb';
    public const SOURCE_DIRECT_URL = 'direct_url';

    /** Every source value valid in the `source` column - used by controller validation's `in:` rule. */
    public const SOURCES = [
        self::SOURCE_CURSEFORGE,
        self::SOURCE_MODRINTH,
        self::SOURCE_FTB,
        self::SOURCE_DIRECT_URL,
    ];

    /**
     * Job types that touch server files and must be mutually exclusive per
     * server. Deliberately server-wide (not per-mod-slot) even for the mod_*
     * types - concurrent modpack and individual-mod writes could otherwise
     * race against the same mods/ directory over Wings.
     */
    public const ACTIVE_OPERATION_TYPES = [
        self::TYPE_INSTALL,
        self::TYPE_UPDATE,
        self::TYPE_UNINSTALL,
        self::TYPE_ROLLBACK,
        self::TYPE_MOD_INSTALL,
        self::TYPE_MOD_UPDATE,
        self::TYPE_MOD_UNINSTALL,
    ];

    /** Job types that represent an individual mod operation, not a full modpack. */
    public const MOD_OPERATION_TYPES = [
        self::TYPE_MOD_INSTALL,
        self::TYPE_MOD_UPDATE,
        self::TYPE_MOD_UNINSTALL,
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
