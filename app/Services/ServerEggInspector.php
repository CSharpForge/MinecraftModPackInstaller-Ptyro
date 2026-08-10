<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Services;

use Throwable;
use Pterodactyl\Models\Server;

/**
 * Reads whatever loader-identifying signal a server's egg exposes, for
 * EggCompatibilityChecker to compare against a modpack's requirements.
 * Confirmed against a real panel on 2026-08-01 (see CLAUDE.md's "Unverified
 * assumptions" section) that $server->egg->name/->image/->startup all
 * resolve, but wrapped defensively anyway since egg naming/fields aren't a
 * guaranteed schema across every possible panel/egg-repo combination.
 */
class ServerEggInspector
{
    /**
     * @return array{eggName: ?string, nestName: ?string, dockerImage: ?string, startupCommand: ?string}
     */
    public function describe(Server $server): array
    {
        try {
            return [
                'eggName' => $server->egg->name ?? null,
                'nestName' => $server->nest->name ?? null,
                'dockerImage' => $server->image ?? null,
                'startupCommand' => $server->startup ?? null,
            ];
        } catch (Throwable $exception) {
            return [
                'eggName' => null,
                'nestName' => null,
                'dockerImage' => null,
                'startupCommand' => null,
            ];
        }
    }
}
