<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers;

use Pterodactyl\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Services\UploadSource;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Jobs\CleanupModpackUploadsJob;
use Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Http\Controllers\Concerns\ResolvesServer;
use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Client\BlueprintClientLibrary as BlueprintExtensionLibrary;

/**
 * Accepts a drag-and-drop/picked local file (a modpack zip/.mrpack on the
 * Modpacks tab, or a bare mod jar on the Mods tab) and stashes it under
 * storage/app/mcmodpack/uploads/{uploadId} for a later preview/install job to
 * pick up via UploadSource - see that class's docblock for why $file_id
 * doubles as the original filename in the install/preview request that
 * follows this upload.
 *
 * This is the one other place (besides Direct URL) that writes
 * user-controlled bytes to local disk server-side, but has no SSRF surface
 * of its own (no outbound fetch happens here) - the risk is disk usage /
 * zip-bomb-shaped content, not network access, so it's gated by its own
 * toggle (default on, unlike Direct URL's default-off) plus a size cap.
 */
class UploadController extends Controller
{
    use ResolvesServer;

    private const DEFAULT_MAX_FILE_SIZE_MB = 512;

    public function __construct(private BlueprintExtensionLibrary $blueprint)
    {
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $server = $this->authorizeServer($request, $server);

        if (!$this->uploadEnabled()) {
            return new JsonResponse(['error' => 'upload_disabled'], 409);
        }

        $maxMb = max(1, (int) $this->blueprint->dbGet('mcmodpack', 'config:upload_max_file_size_mb', self::DEFAULT_MAX_FILE_SIZE_MB));

        $data = $request->validate([
            'file' => ['required', 'file', 'max:' . ($maxMb * 1024)],
        ]);

        $file = $data['file'];
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (!in_array($extension, ['zip', 'mrpack', 'jar'], true)) {
            return new JsonResponse(['error' => 'unsupported_file_type'], 422);
        }

        $uploadsDir = UploadSource::uploadsDir();
        @mkdir($uploadsDir, 0755, true);

        $uploadId = bin2hex(random_bytes(16));
        $file->move($uploadsDir, $uploadId);

        CleanupModpackUploadsJob::dispatch();

        return new JsonResponse([
            'upload_id' => $uploadId,
            'file_name' => $file->getClientOriginalName(),
        ], 201);
    }

    /**
     * No SSRF surface (unlike Direct URL), so this defaults on - an admin
     * only needs to turn it off to reclaim the attack surface of arbitrary
     * user-supplied zip content ever touching local disk at all.
     */
    private function uploadEnabled(): bool
    {
        return $this->blueprint->dbGet('mcmodpack', 'config:upload_enabled', '1') !== '0';
    }
}
