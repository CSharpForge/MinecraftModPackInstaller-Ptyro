<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\Concerns;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Pterodactyl\Models\Permission;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

trait ResolvesServer
{
    /**
     * Confirm the requesting user is allowed to reinstall this server.
     *
     * The {server} route parameter is already resolved to a Server model by
     * Pterodactyl's own client-API route binding (confirmed empirically -
     * Blueprint's client router shares it), so there's no need to look it up
     * by hand here - only the authorization check is ours to do.
     */
    protected function authorizeServer(Request $request, Server $server): Server
    {
        if (!$request->user()->can(Permission::ACTION_SETTINGS_REINSTALL, $server)) {
            throw new AccessDeniedHttpException('You do not have permission to install a modpack on this server.');
        }

        return $server;
    }
}
