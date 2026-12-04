<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directives', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('issued_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('work_item_id')->nullable()->constrained('work_items')->nullOnDelete();
            $table->foreignUuid('feature_id')->nullable()->constrained('features')->nullOnDelete();
            $table->string('type', 50);
            $table->string('source', 32);
            $table->string('status', 32)->default('Pending');
            $table->longText('instructions')->nullable();
            $table->string('expected_status', 32)->nullable();
            $table->unsignedBigInteger('expected_source_revision')->nullable();
            $table->string('target_status', 32)->nullable();
            $table->json('payload')->nullable();
            $table->string('idempotency_key', 128);
            $table->dateTime('available_at', 6);
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('acknowledged_at', 6)->nullable();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->longText('last_error')->nullable();
            $table->json('result')->nullable();
            $table->timestamps(6);

            $table->unique(['installation_id', 'idempotency_key']);
            $table->index(['installation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('directives');
    }
};
