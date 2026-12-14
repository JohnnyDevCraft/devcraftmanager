<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Per-installation epoch history: one current epoch, older ones superseded.
     */
    public function up(): void
    {
        Schema::create('sync_epochs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->uuid('source_epoch');
            $table->dateTime('adopted_at', 6);
            $table->dateTime('superseded_at', 6)->nullable();

            $table->unique(['installation_id', 'source_epoch']);
        });

        $this->backfill();
    }

    /**
     * The epoch of each installation's most recently updated cursor is current;
     * any other cursor epoch is superseded.
     */
    public function backfill(): void
    {
        $now = now();

        DB::table('sync_cursors')
            ->orderBy('installation_id')
            ->orderByDesc('updated_at')
            ->get(['installation_id', 'source_epoch', 'updated_at'])
            ->groupBy('installation_id')
            ->each(function ($cursors, string $installationId) use ($now): void {
                $current = $cursors->first()->source_epoch;

                foreach ($cursors->pluck('source_epoch')->unique() as $epoch) {
                    DB::table('sync_epochs')->insertOrIgnore([
                        'id' => (string) Str::uuid(),
                        'installation_id' => $installationId,
                        'source_epoch' => $epoch,
                        'adopted_at' => $now,
                        'superseded_at' => $epoch === $current ? null : $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_epochs');
    }
};
