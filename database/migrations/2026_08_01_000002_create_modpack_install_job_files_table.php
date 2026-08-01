<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modpack_install_job_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('modpack_install_job_id');
            $table->string('relative_path');
            $table->string('file_type');
            $table->string('action');
            $table->boolean('existed_before')->default(false);
            $table->string('backup_storage_path')->nullable();
            $table->string('backup_skipped_reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->foreign('modpack_install_job_id')->references('id')->on('modpack_install_jobs')->onDelete('cascade');
            $table->index(['modpack_install_job_id', 'file_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modpack_install_job_files');
    }
};
