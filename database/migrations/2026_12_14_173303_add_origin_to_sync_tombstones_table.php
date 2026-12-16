<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Record whether a tombstone came from the source or was inferred by a
     * reconciliation, so inferred ones can be repaired.
     */
    public function up(): void
    {
        Schema::table('sync_tombstones', function (Blueprint $table) {
            $table->string('origin', 16)->default('source')->after('source_revision');
        });

        $this->backfill();
    }

    /**
     * Reconciliation never stored a source deletion time, so a tombstone
     * without one was inferred.
     */
    public function backfill(): void
    {
        DB::table('sync_tombstones')->whereNull('source_deleted_at')->update(['origin' => 'inferred']);
    }

    public function down(): void
    {
        Schema::table('sync_tombstones', function (Blueprint $table) {
            $table->dropColumn('origin');
        });
    }
};
