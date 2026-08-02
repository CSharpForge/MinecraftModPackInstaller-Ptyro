<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->dropForeign(['target_job_id']);
            $table->dropColumn('target_job_id');
        });
    }

    public function down(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->unsignedBigInteger('target_job_id')->nullable()->after('previous_job_id');
            $table->foreign('target_job_id')->references('id')->on('modpack_install_jobs')->onDelete('set null');
        });
    }
};
