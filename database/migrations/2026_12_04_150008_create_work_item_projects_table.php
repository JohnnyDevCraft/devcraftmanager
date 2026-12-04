<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_item_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->foreignUuid('work_item_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->boolean('writes');
            $table->string('added_by', 32)->default('Operator');
            $table->boolean('changed_by_agent')->default(false);
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
            $table->unique(['work_item_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_item_projects');
    }
};
