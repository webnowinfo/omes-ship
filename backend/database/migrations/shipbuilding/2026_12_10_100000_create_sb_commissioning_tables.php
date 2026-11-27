<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5a (docs/shipbuilding §7.1): test procedures, system tests with their
 * results, and the punch list.
 *
 *  - A procedure (code + revision) lists the items to check; it may name the
 *    ITP item whose parties witness it (the Phase 3 inspection flow).
 *  - A test is a procedure run on a system: its items are copied into its
 *    results when it is created, so a later revision of the procedure does
 *    not change a test already planned or done.
 *  - A punch item is a defect found on a walk-down: category A (before test
 *    or mechanical completion), B (before delivery), C (may stay open at
 *    delivery with the owner's agreement); cleared by the yard, verified by
 *    the party that raised it, then closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_test_procedures', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('revision', 20)->default('A');
            $table->string('title');
            $table->string('stage', 20); // mc_check | harbour_test | dock_trial | sea_trial | inclining
            $table->string('system_kind', 100)->nullable(); // e.g. "Fuel oil transfer": suggests the procedure for matching systems
            $table->foreignId('itp_item_id')->nullable()->constrained('sb_itp_items')->nullOnDelete(); // witnesses
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_test_procedure_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_procedure_id')->constrained('sb_test_procedures')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(10);
            $table->string('description', 500);
            $table->string('acceptance_criteria', 500)->nullable();
            $table->string('value_type', 10)->default('boolean'); // boolean | number | text
            $table->string('unit', 20)->nullable();
            $table->decimal('min', 14, 4)->nullable();
            $table->decimal('max', 14, 4)->nullable();
            $table->boolean('witness_owner')->default(false);
            $table->boolean('witness_class')->default(false);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('test_no', 40);
            $table->foreignId('system_id')->constrained('sb_systems')->cascadeOnDelete();
            $table->foreignId('test_procedure_id')->nullable()->constrained('sb_test_procedures')->nullOnDelete();
            // Frozen from the procedure at creation.
            $table->string('procedure_code', 40);
            $table->string('procedure_revision', 20);
            $table->string('title');
            $table->string('stage', 20);
            $table->dateTime('planned_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('status', 20)->default('planned'); // planned | ready | in_progress | passed | passed_with_punch | failed
            $table->foreignId('inspection_request_id')->nullable()->constrained('sb_inspection_requests')->nullOnDelete();
            $table->foreignId('retest_of_id')->nullable()->constrained('sb_tests')->nullOnDelete();
            $table->foreignId('finished_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('result_note')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'status']);
            $table->index('system_id');
        });

        Schema::create('sb_test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained('sb_tests')->cascadeOnDelete();
            // Frozen from the procedure item.
            $table->unsignedInteger('sort_order');
            $table->string('description', 500);
            $table->string('acceptance_criteria', 500)->nullable();
            $table->string('value_type', 10);
            $table->string('unit', 20)->nullable();
            $table->decimal('min', 14, 4)->nullable();
            $table->decimal('max', 14, 4)->nullable();
            $table->boolean('witness_owner')->default(false);
            $table->boolean('witness_class')->default(false);
            // Recorded.
            $table->string('value', 500)->nullable();
            $table->boolean('is_passed')->nullable();
            $table->string('comment', 1000)->nullable();
            $table->foreignId('recorded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sb_punch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('punch_no', 40);
            $table->foreignId('system_id')->nullable()->constrained('sb_systems')->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained('sb_zones')->nullOnDelete();
            $table->foreignId('test_id')->nullable()->constrained('sb_tests')->nullOnDelete();
            $table->string('category', 1); // A | B | C
            $table->text('description');
            $table->string('location', 150)->nullable();
            $table->string('raised_by_party', 10); // yard_qc | owner | class
            $table->foreignId('raised_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('responsible_trade_id')->nullable()->constrained('sb_trades')->nullOnDelete();
            $table->foreignId('contractor_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->string('status', 10)->default('open'); // open | cleared | verified | closed
            $table->dateTime('cleared_at')->nullable();
            $table->foreignId('cleared_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('clearance_note', 1000)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'status', 'category']);
            $table->index('system_id');
        });

        DB::statement('CREATE UNIQUE INDEX sb_test_procedures_code_unique ON sb_test_procedures (code, revision) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_tests_no_unique ON sb_tests (project_id, test_no) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_punch_items_no_unique ON sb_punch_items (project_id, punch_no) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_punch_items');
        Schema::dropIfExists('sb_test_results');
        Schema::dropIfExists('sb_tests');
        Schema::dropIfExists('sb_test_procedure_items');
        Schema::dropIfExists('sb_test_procedures');
    }
};
