<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A single requester may evaluate a specific delivery only once. This migration
 * enforces that invariant at the DB level so a race between two parallel submits
 * still rejects the second one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_evaluations', function (Blueprint $table) {
            $table->unique(
                ['tenant_id', 'delivery_request_id', 'submitted_by_user_id'],
                'service_evaluations_one_per_submitter'
            );
        });
    }

    public function down(): void
    {
        Schema::table('service_evaluations', function (Blueprint $table) {
            $table->dropUnique('service_evaluations_one_per_submitter');
        });
    }
};
