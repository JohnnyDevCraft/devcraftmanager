<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('work_item_id')->nullable()->constrained('work_items')->cascadeOnDelete();
            $table->foreignUuid('feature_id')->nullable()->constrained('features')->cascadeOnDelete();
            $table->foreignUuid('directive_id')->nullable()->constrained('directives')->nullOnDelete();
            $table->uuid('source_event_id')->nullable();
            $table->string('previous_status', 32)->nullable();
            $table->string('new_status', 32);
            $table->longText('reason')->nullable();
            $table->dateTime('occurred_at', 6)->nullable();
            $table->dateTime('observed_at', 6);

            $table->index(['installation_id', 'observed_at']);
            $table->index(['work_item_id', 'observed_at']);
            $table->index(['feature_id', 'observed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_history');
    }
};
