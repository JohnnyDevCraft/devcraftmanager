<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sync_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('batch_number');
            $table->string('entity_type', 100);
            $table->char('payload_hash', 64);
            $table->unsignedInteger('record_count');
            $table->unsignedBigInteger('first_revision')->nullable();
            $table->unsignedBigInteger('last_revision')->nullable();
            $table->string('status', 32);
            $table->dateTime('received_at', 6);
            $table->dateTime('processed_at', 6)->nullable();
            $table->text('error_message')->nullable();

            $table->unique(['sync_session_id', 'batch_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_batches');
    }
};
