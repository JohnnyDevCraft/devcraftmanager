<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->integer('number');
            $table->string('name', 400);
            $table->longText('description')->nullable();
            $table->longText('repo_steps')->nullable();
            $table->longText('acceptance_criteria')->nullable();
            $table->string('system', 32)->default('AdHoc');
            $table->string('external_id')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->dateTime('date_created', 6);
            $table->string('status', 32)->default('Unapproved');
            $table->dateTime('date_completed', 6)->nullable();
            $table->string('automation_level', 32)->default('None');
            $table->longText('last_error')->nullable();
            $table->dateTime('last_error_at', 6)->nullable();
            $table->dateTime('last_error_dismissed_at', 6)->nullable();
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
            $table->unique(['installation_id', 'number']);
            $table->index(['installation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_items');
    }
};
