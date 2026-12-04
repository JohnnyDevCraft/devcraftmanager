<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_docs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_id');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('synced_at', 6);
            $table->foreignUuid('feature_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->text('file_name')->nullable();
            $table->longText('contents');
            $table->char('content_hash', 64);
            $table->unsignedBigInteger('content_size_bytes');
            $table->timestamps(6);
            $table->softDeletes('deleted_at', 6);

            $table->unique(['installation_id', 'source_id']);
            $table->index(['feature_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_docs');
    }
};
