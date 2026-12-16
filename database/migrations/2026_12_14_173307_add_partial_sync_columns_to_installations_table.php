<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dateTime('last_partial_sync_at', 6)->nullable()->after('last_failed_sync_at');
            $table->text('last_partial_sync_message')->nullable()->after('last_partial_sync_at');
        });
    }

    public function down(): void
    {
        Schema::table('installations', function (Blueprint $table) {
            $table->dropColumn(['last_partial_sync_at', 'last_partial_sync_message']);
        });
    }
};
