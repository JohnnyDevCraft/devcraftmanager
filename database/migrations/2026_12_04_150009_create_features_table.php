<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->string('name', 400);
            $table->longText('description');
            $table->dateTime('start_date', 6);
            $table->dateTime('complete_date', 6)->nullable();
            $table->string('status', 32)->default('Discovery');
            $table->string('branch', 512)->nullable();
            $table->foreignUuid('repo_id')->nullable()->constrained('repos')->nullOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('work_item_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active');
            $table->boolean('run_requested')->default(false);
            $table->string('pull_request_url', 2048)->nullable();
            $table->dateTime('status_changed_at', 6);
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
            $table->index(['installation_id', 'status', 'status_changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('features');
    }
};
