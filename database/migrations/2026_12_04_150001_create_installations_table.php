<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('installation_key')->unique();
            $table->string('name');
            $table->string('hostname');
            $table->text('description')->nullable();
            $table->string('operating_system', 100)->nullable();
            $table->string('devcraft_version', 50)->nullable();
            $table->string('service_version', 50)->nullable();
            $table->unsignedInteger('source_schema_version')->nullable();
            $table->string('protocol_version', 32)->nullable();
            $table->unsignedInteger('sync_interval_seconds')->default(60);
            $table->unsignedInteger('active_work_count')->nullable();
            $table->unsignedInteger('active_agent_count')->nullable();
            $table->dateTime('registered_at', 6);
            $table->dateTime('last_heartbeat_at', 6)->nullable();
            $table->dateTime('last_successful_sync_at', 6)->nullable();
            $table->dateTime('last_failed_sync_at', 6)->nullable();
            $table->text('last_sync_error')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('remote_directives_enabled')->default(false);
            $table->dateTime('disconnected_at', 6)->nullable();
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installations');
    }
};
