<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Http\Controllers\Concerns;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Pterodactyl\Models\Permission;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

trait ResolvesServer
{
    /**
     * Resolve the {server} route parameter (uuid or 8-char uuidShort) to a
     * Server model and confirm the requesting user is allowed to reinstall it.
     *
     * Blueprint's client router does not sit behind Pterodactyl's own
     * server-ownership middleware, so this is done by hand here rather than
     * relying on implicit route-model-binding/middleware.
     */
    protected function resolveAuthorizedServer(Request $request, string $identifier): Server
    {
        $server = Server::query()
            ->where(strlen($identifier) === 8 ? 'uuidShort' : 'uuid', $identifier)
            ->first();

        if (!$server) {
            throw new NotFoundHttpException('No such server.');
        }

        if (!$request->user()->can(Permission::ACTION_SETTINGS_REINSTALL, $server)) {
            throw new AccessDeniedHttpException('You do not have permission to install a modpack on this server.');
        }

        return $server;
    }
}
