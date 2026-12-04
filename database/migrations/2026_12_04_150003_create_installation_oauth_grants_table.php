<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_oauth_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('installation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();

            // Passport's oauth_clients.id is a UUID (CHAR(36)) in this application.
            $table->foreignUuid('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();

            $table->string('grant_reference')->unique();
            $table->json('scopes');
            $table->dateTime('authorized_at', 6);
            $table->dateTime('last_used_at', 6)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_oauth_grants');
    }
};
