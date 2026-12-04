<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_tombstones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->uuid('source_id');
            $table->uuid('source_epoch');
            $table->unsignedBigInteger('source_revision');
            $table->dateTime('source_deleted_at', 6)->nullable();
            $table->dateTime('received_at', 6);

            $table->unique(
                ['installation_id', 'entity_type', 'source_id', 'source_epoch'],
                'sync_tombstones_identity_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_tombstones');
    }
};
