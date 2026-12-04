<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_cursors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->uuid('source_epoch');
            $table->unsignedBigInteger('last_applied_revision')->default(0);
            $table->dateTime('last_full_sync_at', 6)->nullable();
            $table->dateTime('last_incremental_sync_at', 6)->nullable();
            $table->timestamps(6);

            $table->unique(['installation_id', 'entity_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_cursors');
    }
};
