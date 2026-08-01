<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models;

use Pterodactyl\Models\Server;
use Illuminate\Database\Eloquent\Model;

/**
 * Tracks, per server, which ModpackInstallJob (if any) reflects what is
 * currently installed. This pointer only ever advances when a job reaches
 * STATUS_COMPLETED (see InstallModpackJob/UninstallModpackJob/RollbackModpackJob)
 * - a failed operation never moves it, so it always reflects real server state.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $current_job_id
 */
class ModpackInstallState extends Model
{
    protected $table = 'modpack_install_states';

    protected $fillable = [
        'server_id',
        'current_job_id',
    ];

    protected $casts = [
        'server_id' => 'integer',
        'current_job_id' => 'integer',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class);
    }

    public function currentJob()
    {
        return $this->belongsTo(ModpackInstallJob::class, 'current_job_id');
    }

    public static function forServer(Server $server): self
    {
        return self::query()->firstOrCreate(['server_id' => $server->id]);
    }
}
