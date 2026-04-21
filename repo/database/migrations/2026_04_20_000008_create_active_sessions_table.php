<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('active_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('tenant_id');
            $table->string('device_fingerprint', 64);
            $table->string('token_id', 128)->nullable();
            $table->timestampTz('issued_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['user_id', 'revoked_at']);
        });

        DB::statement("
            CREATE UNIQUE INDEX active_sessions_user_fp_unique
            ON active_sessions (user_id, device_fingerprint)
            WHERE revoked_at IS NULL
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('active_sessions');
    }
};
