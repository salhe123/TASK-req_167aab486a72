<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('status')->default('DRAFT'); // DRAFT | PUBLISHED | OFFLINE
            $table->uuid('current_version_id')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('training_question_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('question_id');
            $table->unsignedInteger('version_no');
            $table->text('prompt_html');
            $table->text('answer_html');
            $table->string('topic')->nullable();
            $table->string('difficulty'); // EASY | MEDIUM | HARD
            $table->jsonb('tags')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('question_id')->references('id')->on('training_questions')->cascadeOnDelete();
            $table->unique(['question_id', 'version_no']);
        });

        Schema::create('training_question_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('question_id')->nullable();
            $table->uuid('uuid')->unique();
            $table->string('path');
            $table->string('mime', 80);
            $table->unsignedBigInteger('bytes');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('question_id')->references('id')->on('training_questions')->nullOnDelete();
        });

        Schema::create('training_question_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('actor_user_id');
            $table->string('source_filename');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->string('status')->default('PENDING'); // PENDING | CONFIRMED | DISCARDED
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('training_question_staging', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('import_batch_id');
            $table->unsignedInteger('row_no');
            $table->jsonb('payload');
            $table->jsonb('errors')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('import_batch_id')->references('id')->on('training_question_imports')->cascadeOnDelete();
        });

        foreach (['training_questions', 'training_question_assets', 'training_question_imports', 'training_question_staging'] as $t) {
            DB::statement("ALTER TABLE {$t} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$t} FORCE ROW LEVEL SECURITY");
            DB::statement("
                CREATE POLICY tenant_isolation ON {$t}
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
    }

    public function down(): void
    {
        Schema::dropIfExists('training_question_staging');
        Schema::dropIfExists('training_question_imports');
        Schema::dropIfExists('training_question_assets');
        Schema::dropIfExists('training_question_versions');
        Schema::dropIfExists('training_questions');
    }
};
