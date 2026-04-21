<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('label');
            $table->text('address_masked');
            $table->binary('address_full_encrypted');
            $table->decimal('lat_reduced', 8, 3);
            $table->decimal('lng_reduced', 8, 3);
            $table->binary('lat_full_encrypted');
            $table->binary('lng_full_encrypted');
            $table->boolean('is_allowlisted')->default(false);
            $table->boolean('is_blocklisted')->default(false);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'is_blocklisted']);
        });

        DB::statement('ALTER TABLE locations ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE locations FORCE ROW LEVEL SECURITY');
        DB::statement("
            CREATE POLICY tenant_isolation ON locations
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
        Schema::dropIfExists('locations');
    }
};
