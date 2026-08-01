<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->string('job_type')->default('install')->after('status');
            $table->unsignedBigInteger('previous_job_id')->nullable()->after('job_type');
            $table->unsignedBigInteger('target_job_id')->nullable()->after('previous_job_id');
            $table->json('excluded_file_ids')->nullable()->after('target_job_id');
            $table->json('preview_result')->nullable()->after('excluded_file_ids');
            $table->boolean('has_file_errors')->default(false)->after('preview_result');

            $table->foreign('previous_job_id')->references('id')->on('modpack_install_jobs')->onDelete('set null');
            $table->foreign('target_job_id')->references('id')->on('modpack_install_jobs')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('modpack_install_jobs', function (Blueprint $table) {
            $table->dropForeign(['previous_job_id']);
            $table->dropForeign(['target_job_id']);
            $table->dropColumn(['job_type', 'previous_job_id', 'target_job_id', 'excluded_file_ids', 'preview_result', 'has_file_errors']);
        });
    }
};
