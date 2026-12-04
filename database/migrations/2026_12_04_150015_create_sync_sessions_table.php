<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_request_id');
            $table->string('sync_type', 32);
            $table->string('status', 32);
            $table->uuid('source_epoch');
            $table->unsignedInteger('records_received')->default(0);
            $table->unsignedInteger('records_created')->default(0);
            $table->unsignedInteger('records_updated')->default(0);
            $table->unsignedInteger('records_deleted')->default(0);
            $table->dateTime('started_at', 6);
            $table->dateTime('completed_at', 6)->nullable();
            $table->longText('error_message')->nullable();
            $table->timestamps(6);

            $table->unique(['installation_id', 'client_request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_sessions');
    }
};
