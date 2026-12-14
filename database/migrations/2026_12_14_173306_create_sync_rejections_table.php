<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records Manager refused, kept until the record is accepted or deleted
     * by the source.
     */
    public function up(): void
    {
        Schema::create('sync_rejections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->uuid('source_id');
            $table->string('reason_code', 32);
            $table->text('message');
            $table->string('parent_entity_type', 100)->nullable();
            $table->uuid('parent_source_id')->nullable();
            $table->dateTime('first_seen_at', 6);
            $table->dateTime('last_seen_at', 6);
            $table->dateTime('resolved_at', 6)->nullable();

            $table->unique(['installation_id', 'entity_type', 'source_id'], 'sync_rejections_identity_unique');
            $table->index(['installation_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_rejections');
    }
};
