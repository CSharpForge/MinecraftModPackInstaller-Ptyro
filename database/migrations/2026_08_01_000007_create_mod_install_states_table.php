<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mod_install_states', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->string('source');
            $table->string('source_project_id');
            $table->unsignedBigInteger('current_job_id')->nullable();
            $table->timestamps();

            $table->foreign('server_id')->references('id')->on('servers')->onDelete('cascade');
            $table->foreign('current_job_id')->references('id')->on('modpack_install_jobs')->onDelete('set null');
            $table->unique(['server_id', 'source', 'source_project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mod_install_states');
    }
};
