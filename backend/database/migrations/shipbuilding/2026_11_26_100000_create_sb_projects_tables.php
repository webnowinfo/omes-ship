<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1a (docs/shipbuilding §3.2): vessel types, vessels, projects and their
 * milestones.
 *
 * A vessel is registered independently of any project — a repaired ship comes
 * back many times — and a project is one newbuild, repair or conversion
 * contract on a vessel. Milestones carry the contractual dates and, where the
 * contract ties instalments to them, the payment share.
 *
 * Unique codes are partial (`WHERE deleted_at IS NULL`) so a code frees up
 * after a soft delete; COALESCE covers single-tenant installs (tenant_id NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_vessel_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_vessels', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable(); // may be empty until the ship is named
            $table->string('hull_no', 50)->nullable();
            $table->string('imo_no', 7)->nullable();
            $table->foreignId('vessel_type_id')->constrained('sb_vessel_types');
            $table->foreignId('owner_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('class_society', 50)->nullable();
            $table->string('class_notation')->nullable();
            $table->string('flag', 2)->nullable(); // ISO 3166-1 alpha-2
            $table->decimal('loa_m', 8, 2)->nullable();
            $table->decimal('beam_m', 8, 2)->nullable();
            $table->decimal('depth_m', 8, 2)->nullable();
            $table->decimal('design_draft_m', 8, 2)->nullable();
            $table->decimal('lightship_t', 12, 2)->nullable();
            $table->decimal('dwt_t', 12, 2)->nullable();
            $table->unsignedInteger('gt')->nullable();
            $table->boolean('built_by_us')->default(true);
            $table->date('delivered_at')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_projects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->string('type', 20); // newbuild | repair | conversion
            $table->foreignId('vessel_id')->constrained('sb_vessels');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('series_code', 50)->nullable(); // groups sister ships
            $table->string('status', 20)->default('planning');
            $table->date('contract_signed_at')->nullable();
            $table->date('planned_start_date');
            $table->date('planned_end_date');
            $table->decimal('budget_hours', 12, 1)->nullable();
            $table->decimal('contract_value', 16, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->foreignId('project_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['status', 'planned_end_date']);
        });

        Schema::create('sb_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('type', 30); // contract | steel_cutting | keel_laying | launching | sea_trials | delivery | custom
            $table->string('name');
            $table->date('planned_date')->nullable();
            $table->date('forecast_date')->nullable();
            $table->date('actual_date')->nullable();
            $table->boolean('is_contractual')->default(false);
            $table->decimal('payment_pct', 5, 2)->nullable();
            $table->date('invoiced_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'sort_order']);
        });

        DB::statement('CREATE UNIQUE INDEX sb_vessel_types_code_unique ON sb_vessel_types (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_vessels_hull_no_unique ON sb_vessels (hull_no, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL AND hull_no IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX sb_vessels_imo_no_unique ON sb_vessels (imo_no, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL AND imo_no IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX sb_projects_code_unique ON sb_projects (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_milestones');
        Schema::dropIfExists('sb_projects');
        Schema::dropIfExists('sb_vessels');
        Schema::dropIfExists('sb_vessel_types');
    }
};
