<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('tenant_id');
            $table->string('resource_type');
            $table->uuid('resource_id')->nullable();
            $table->text('reason');
            $table->uuid('granted_by');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('granted_by')->references('id')->on('users')->cascadeOnDelete();

            $table->index(['user_id', 'resource_type', 'resource_id']);
            $table->index(['tenant_id', 'resource_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_grants');
    }
};
