<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->string('name', 400);
            $table->longText('description')->nullable();
            $table->string('remote_repo_url', 2048);
            $table->longText('architecture');
            $table->longText('discovery')->nullable();
            $table->longText('theme')->nullable();
            $table->longText('design')->nullable();
            $table->longText('standards')->nullable();
            $table->longText('model')->nullable();
            $table->longText('governance')->nullable();
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
