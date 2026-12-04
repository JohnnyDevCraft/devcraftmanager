<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('installation_id')->nullable()->constrained('installations')->nullOnDelete();
            $table->foreignUuid('directive_id')->nullable()->constrained('directives')->nullOnDelete();
            $table->string('actor_type', 32);
            $table->string('action', 100);
            $table->string('entity_type', 100)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->string('request_id', 128)->nullable();
            $table->json('metadata')->nullable();
            $table->dateTime('occurred_at', 6);

            $table->index(['installation_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
