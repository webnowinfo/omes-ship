<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5b (docs/shipbuilding §7.1–7.2): system completions, trial campaigns
 * and the owner's agreement to leave a category-C punch item open at
 * delivery.
 *
 *  - A completion is one stage of one system: mechanical completion,
 *    commissioned, handed over. The yard signs, the owner countersigns; the
 *    stage counts once both have. It covers the system's subsystems too.
 *  - A trial campaign (dock trial, sea trials) groups the trial tests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_system_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('system_id')->constrained('sb_systems')->cascadeOnDelete();
            $table->string('stage', 30); // mechanical_completion | commissioned | handed_over
            $table->foreignId('signed_yard_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('signed_at')->nullable(); // the yard's signature
            $table->foreignId('signed_owner_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('owner_signed_at')->nullable();
            $table->boolean('owner_on_behalf')->default(false); // the yard recorded the owner's paper signature
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_trial_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->string('kind', 10); // dock | sea
            $table->string('name', 150);
            $table->date('planned_start')->nullable();
            $table->date('planned_end')->nullable();
            $table->dateTime('actual_start')->nullable();
            $table->dateTime('actual_end')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('sb_tests', function (Blueprint $table) {
            $table->foreignId('campaign_id')->nullable()->constrained('sb_trial_campaigns')->nullOnDelete();
        });

        Schema::table('sb_punch_items', function (Blueprint $table) {
            $table->dateTime('owner_agreed_at')->nullable(); // category C: the owner accepts it open at delivery
            $table->foreignId('owner_agreed_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX sb_system_completions_stage_unique ON sb_system_completions (system_id, stage) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::table('sb_punch_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_agreed_by_id');
            $table->dropColumn('owner_agreed_at');
        });
        Schema::table('sb_tests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
        });
        Schema::dropIfExists('sb_trial_campaigns');
        Schema::dropIfExists('sb_system_completions');
    }
};
