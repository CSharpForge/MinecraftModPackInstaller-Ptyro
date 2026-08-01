<?php

namespace Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Console\Commands;

use Illuminate\Console\Command;
use Pterodactyl\BlueprintFramework\Extensions\modpackinstaller\Jobs\CleanupModpackBackupsJob;

/**
 * Manual/cron entry point running the same sweep CleanupModpackBackupsJob
 * already runs opportunistically after every install (see that class for
 * why it isn't purely schedule-driven). Whether this command is
 * auto-discovered depends on conf.yml's `data.console` hook actually
 * working in this Blueprint version (unverified as of writing - conf.yml's
 * `console` key was left blank rather than guessed at, since a wrong value
 * risks breaking the whole build). Confirm with `php artisan list | grep
 * modpackinstaller` after a build; if it's missing, either register this
 * command manually (e.g. via a scheduled cron calling `php artisan
 * modpackinstaller:cleanup-backups` directly) or just rely on the
 * opportunistic per-install sweep, which needs no wiring at all.
 */
class CleanupModpackBackups extends Command
{
    protected $signature = 'modpackinstaller:cleanup-backups {--older-than=30 : Delete backups for jobs older than this many days}';

    protected $description = 'Delete local modpack install file backups older than the given horizon';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('older-than'));

        (new CleanupModpackBackupsJob($days))->handle();

        $this->info(sprintf('Swept modpack install backups older than %d day(s).', $days));

        return self::SUCCESS;
    }
}
