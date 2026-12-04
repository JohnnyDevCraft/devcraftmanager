<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->foreignUuid('feature_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('status', 32);
            $table->longText('content')->nullable();
            $table->dateTime('log_date', 6)->nullable();
            $table->string('author_name')->nullable();
            $table->string('author_type', 32)->nullable();
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
            $table->index(['feature_id', 'log_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_logs');
    }
};
