<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models;

use Pterodactyl\Models\Server;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $server_id
 * @property int $user_id
 * @property int $curseforge_mod_id
 * @property int $curseforge_file_id
 * @property string|null $modpack_name
 * @property string|null $file_name
 * @property string|null $minecraft_version
 * @property string|null $mod_loader
 * @property string $status
 * @property string|null $log
 */
class ModpackInstallJob extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_DOWNLOADING = 'downloading';
    public const STATUS_INSTALLING = 'installing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    protected $table = 'modpack_install_jobs';

    protected $fillable = [
        'server_id',
        'user_id',
        'curseforge_mod_id',
        'curseforge_file_id',
        'modpack_name',
        'file_name',
        'minecraft_version',
        'mod_loader',
        'status',
        'log',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class);
    }

    public function appendLog(string $line): void
    {
        $this->log = trim(($this->log ?? '') . "\n" . now()->toDateTimeString() . ' - ' . $line);
        $this->save();
    }
}
