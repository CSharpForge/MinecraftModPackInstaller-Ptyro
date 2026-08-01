<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->json('egg_compatibility')->nullable()->after('mod_loader');
        });
    }

    public function down(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->dropColumn('egg_compatibility');
        });
    }
};
