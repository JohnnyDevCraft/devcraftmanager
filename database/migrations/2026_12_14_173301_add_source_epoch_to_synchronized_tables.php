<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Synchronized tables; each name is also the wire entity type.
     *
     * @var list<string>
     */
    private const array TABLES = [
        'projects',
        'repo_groups',
        'repos',
        'work_items',
        'work_item_projects',
        'features',
        'feature_docs',
        'feature_logs',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->uuid('source_epoch')->nullable()->after('source_revision');
            });
        }

        $this->backfill();
    }

    /**
     * Copy each installation's cursor epoch onto its rows. Rows of a type with
     * no cursor keep a null epoch, which counts as another epoch.
     */
    public function backfill(): void
    {
        foreach (self::TABLES as $tableName) {
            DB::table($tableName)->update([
                'source_epoch' => DB::table('sync_cursors')
                    ->select('sync_cursors.source_epoch')
                    ->whereColumn('sync_cursors.installation_id', "{$tableName}.installation_id")
                    ->where('sync_cursors.entity_type', $tableName)
                    ->limit(1),
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('source_epoch');
            });
        }
    }
};
