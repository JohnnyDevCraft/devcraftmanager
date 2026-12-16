<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A local-only project has no remote repository URL.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('remote_repo_url', 2048)->nullable()->change();
        });
    }

    /**
     * Local-only projects keep their row with an empty URL.
     */
    public function down(): void
    {
        DB::table('projects')->whereNull('remote_repo_url')->update(['remote_repo_url' => '']);

        Schema::table('projects', function (Blueprint $table) {
            $table->string('remote_repo_url', 2048)->nullable(false)->change();
        });
    }
};
