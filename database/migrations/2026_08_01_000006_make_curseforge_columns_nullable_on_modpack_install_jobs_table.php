<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * curseforge_mod_id/curseforge_file_id were unsignedInteger NOT NULL - now
 * optional since a job's source can be something other than CurseForge.
 * Uses raw SQL rather than Laravel's fluent column->change() because this
 * panel's vendor tree does not include doctrine/dbal (confirmed via
 * `composer show doctrine/dbal` on the dev panel before writing this).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE modpack_install_jobs MODIFY curseforge_mod_id INT UNSIGNED NULL');
        DB::statement('ALTER TABLE modpack_install_jobs MODIFY curseforge_file_id INT UNSIGNED NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE modpack_install_jobs MODIFY curseforge_mod_id INT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE modpack_install_jobs MODIFY curseforge_file_id INT UNSIGNED NOT NULL');
    }
};
