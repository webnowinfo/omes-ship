<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1b (docs/shipbuilding §3.2): work packages and their dependencies.
 *
 * A work package is executed as an ordinary work order — steps, operator
 * screens, labour booking, issues, scheduling all stay core — and this table is
 * its 1:1 shipbuilding extension, so no `work_orders` column changes meaning.
 * Planned dates live on the work order (`planned_start_at` / `planned_end_at`).
 *
 * `hull_unit_id` arrives with the hull breakdown in Phase 2B; `zone_id` and
 * `system_id` with outfitting in Phase 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_work_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->unique()->constrained('work_orders')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('stage', 30);       // fabrication | sub_assembly | block_assembly | pre_outfitting | erection | outfitting | painting | testing | other
            $table->string('discipline', 30);  // hull | machinery | piping | electrical | hvac | accommodation | painting | other
            $table->foreignId('contractor_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->decimal('budget_hours', 10, 1)->default(0);
            $table->decimal('steel_weight_t', 10, 3)->nullable();
            $table->string('progress_method', 20)->default('manual'); // steps | manual | milestone | quantity
            $table->decimal('progress_pct', 5, 2)->default(0);
            $table->string('quantity_unit', 10)->nullable();          // t | m | pcs | m2
            $table->decimal('planned_quantity', 12, 3)->nullable();
            $table->decimal('done_quantity', 12, 3)->nullable();
            $table->dateTime('actual_start_at')->nullable();
            $table->dateTime('actual_finish_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'stage']);
        });

        Schema::create('sb_wp_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predecessor_id')->constrained('sb_work_packages')->cascadeOnDelete();
            $table->foreignId('successor_id')->constrained('sb_work_packages')->cascadeOnDelete();
            $table->string('type', 2)->default('FS'); // FS | SS | FF | SF
            $table->decimal('lag_days', 6, 1)->default(0); // negative = lead
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index('successor_id');
        });

        DB::statement('CREATE UNIQUE INDEX sb_wp_dependencies_pair_unique ON sb_wp_dependencies (predecessor_id, successor_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_wp_dependencies');
        Schema::dropIfExists('sb_work_packages');
    }
};
