<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modpack_install_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('curseforge_mod_id');
            $table->unsignedInteger('curseforge_file_id');
            $table->string('modpack_name')->nullable();
            $table->string('file_name')->nullable();
            $table->string('minecraft_version')->nullable();
            $table->string('mod_loader')->nullable();
            $table->string('status')->default('pending');
            $table->text('log')->nullable();
            $table->timestamps();

            $table->foreign('server_id')->references('id')->on('servers')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modpack_install_jobs');
    }
};
