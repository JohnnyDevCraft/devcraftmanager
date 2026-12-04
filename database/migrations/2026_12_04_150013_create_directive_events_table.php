<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directive_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('directive_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_event_id')->nullable();
            $table->string('previous_status', 32)->nullable();
            $table->string('new_status', 32);
            $table->longText('message')->nullable();
            $table->json('payload')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->dateTime('received_at', 6);

            $table->unique(['directive_id', 'source_event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directive_events');
    }
};
