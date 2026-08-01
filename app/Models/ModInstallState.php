<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Models;

use Pterodactyl\Models\Server;
use Illuminate\Database\Eloquent\Model;

/**
 * Same role as ModpackInstallState, but keyed per independent mod slot
 * (server_id + source + source_project_id) rather than one pointer per
 * server - a server can have any number of individually-installed mods
 * tracked at once, each with its own undo chain.
 *
 * @property int $id
 * @property int $server_id
 * @property string $source
 * @property string $source_project_id
 * @property int|null $current_job_id
 */
class ModInstallState extends Model
{
    protected $table = 'mod_install_states';

    protected $fillable = [
        'server_id',
        'source',
        'source_project_id',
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

    public static function forServerAndMod(Server $server, string $source, string $sourceProjectId): self
    {
        return self::query()->firstOrCreate([
            'server_id' => $server->id,
            'source' => $source,
            'source_project_id' => $sourceProjectId,
        ]);
    }
}
