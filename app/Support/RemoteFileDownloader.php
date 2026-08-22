<?php

namespace Pterodactyl\BlueprintFramework\Extensions\mcmodpack\Support;

use Throwable;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\ConnectionException;

/**
 * The retrying, SSRF-guarded HTTP download shared by every ModpackSource that
 * can be handed a URL it doesn't control (DirectUrlSource, and UploadSource
 * for the remote-file branch a CurseForge-manifest-shaped upload resolves
 * to) - extracted out of DirectUrlSource so this isn't duplicated between the
 * two.
 */
class RemoteFileDownloader
{
    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];

    public static function download(string $url, string $destinationPath): void
    {
        UrlSafetyChecker::assertSafe($url);

        $response = Http::withOptions(['sink' => $destinationPath])
            ->timeout(300)
            ->retry(3, fn (int $attempt) => $attempt * 250, function (Throwable $exception) use ($destinationPath) {
                $retryable = $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && in_array($exception->response->status(), self::RETRYABLE_STATUSES, true));

                if (!$retryable) {
                    return false;
                }

                // A retried sink request must not append to a partial file
                // left by the failed attempt.
                @unlink($destinationPath);

                return true;
            })
            ->get($url);

        $response->throw();
    }
}
