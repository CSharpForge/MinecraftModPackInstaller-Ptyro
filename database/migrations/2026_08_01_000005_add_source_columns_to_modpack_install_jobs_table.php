<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->string('source')->default('curseforge')->after('curseforge_file_id');
            $table->string('source_project_id')->nullable()->after('source');
            $table->string('source_file_id')->nullable()->after('source_project_id');
        });
    }

    public function down(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->dropColumn(['source', 'source_project_id', 'source_file_id']);
        });
    }
};
