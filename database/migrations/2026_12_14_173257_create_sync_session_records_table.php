<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membership of a synchronization session: every live record it received,
     * written or not. A Full or Reconciliation session infers deletions only
     * for source ids that are absent here.
     */
    public function up(): void
    {
        Schema::create('sync_session_records', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('sync_session_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->uuid('source_id');

            $table->unique(['sync_session_id', 'entity_type', 'source_id'], 'sync_session_records_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_session_records');
    }
};
