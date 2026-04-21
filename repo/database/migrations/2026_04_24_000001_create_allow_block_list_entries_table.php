<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allow_block_list_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('target_type'); // COURIER | LOCATION
            $table->uuid('target_id');
            $table->string('mode'); // ALLOW | BLOCK
            $table->text('reason')->nullable();
            $table->uuid('created_by');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->cascadeOnDelete();

            $table->unique(['tenant_id', 'target_type', 'target_id', 'mode']);
        });

        DB::statement('ALTER TABLE allow_block_list_entries ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE allow_block_list_entries FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON allow_block_list_entries
            USING (
                current_setting('app.tenant_id', true) IS NULL
                OR current_setting('app.tenant_id', true) = ''
                OR tenant_id::text = current_setting('app.tenant_id', true)
            )
            WITH CHECK (
                current_setting('app.tenant_id', true) IS NULL
                OR current_setting('app.tenant_id', true) = ''
                OR tenant_id::text = current_setting('app.tenant_id', true)
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('allow_block_list_entries');
    }
};
