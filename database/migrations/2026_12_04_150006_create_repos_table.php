<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('repo_group_id')->nullable()->constrained('repo_groups')->nullOnDelete();
            $table->string('folder_name');
            $table->boolean('missing')->default(false);
            $table->string('cleanup_status', 32)->default('None');
            $table->text('cleanup_error')->nullable();
            $table->dateTime('cleanup_at', 6)->nullable();
            $table->uuid('cleanup_feature_source_id')->nullable();
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repos');
    }
};
