<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1d (docs/shipbuilding §3.2–3.3): a work package's budget split by
 * trade, and the weekly progress snapshots behind the S-curve.
 *
 * Snapshots are written by a scheduled command and overwritten within their
 * week; they are history, not something a user deletes, so they carry no
 * soft delete. Their point is that a revised budget does not rewrite last
 * month's curve.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_work_package_trade_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_package_id')->constrained('sb_work_packages')->cascadeOnDelete();
            $table->foreignId('trade_id')->constrained('sb_trades')->cascadeOnDelete();
            $table->decimal('budget_hours', 10, 1);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_progress_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->date('week_start');                   // Monday
            $table->decimal('budget_hours', 12, 1);       // total package budget at the time
            $table->decimal('planned_hours', 12, 1);      // PV, cumulative
            $table->decimal('earned_hours', 12, 1);       // EV, cumulative
            $table->decimal('actual_hours', 12, 1);       // AC, cumulative
            $table->decimal('steel_erected_t', 12, 3)->nullable(); // from Phase 2B
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'week_start']);
        });

        DB::statement('CREATE UNIQUE INDEX sb_wp_trade_hours_unique ON sb_work_package_trade_hours (work_package_id, trade_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_progress_snapshots');
        Schema::dropIfExists('sb_work_package_trade_hours');
    }
};
