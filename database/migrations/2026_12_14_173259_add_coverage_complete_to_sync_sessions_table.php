<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_sessions', function (Blueprint $table) {
            $table->boolean('coverage_complete')->default(false)->after('source_epoch');
        });
    }

    public function down(): void
    {
        Schema::table('sync_sessions', function (Blueprint $table) {
            $table->dropColumn('coverage_complete');
        });
    }
};
