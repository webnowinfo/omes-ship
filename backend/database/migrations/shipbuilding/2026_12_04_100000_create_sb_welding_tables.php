<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3a (docs/shipbuilding §5.2): welding procedures and welder scopes.
 *
 *  - `sb_pqrs`: procedure qualification records — the tested coupons a WPS rests on.
 *  - `sb_wps`: welding procedure specifications, one row per revision; only an
 *    approved revision can be assigned to a joint or welded to (Phase 3b).
 *  - `sb_welder_scopes`: what a welding qualification (ISO 9606-1 or equal)
 *    actually covers — process, joint type, material group, thickness,
 *    positions — and the six-monthly continuity confirmation; the log of
 *    confirmations keeps who confirmed when.
 *
 * Processes are ISO 4063 numbers (111, 121, 135, 136, 141), material groups
 * ISO/TR 15608 (1.1, 1.2, …), positions ISO 6947 (PA … PG, H-L045, J-L045).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_pqrs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('standard', 50);
            $table->string('process', 10)->nullable();
            $table->string('joint_type', 2)->nullable(); // BW | FW
            $table->string('material_group', 10)->nullable();
            $table->decimal('thickness_mm', 8, 2)->nullable(); // test coupon
            $table->date('tested_at')->nullable();
            $table->string('witnessed_by')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('report_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_wps', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('revision', 10);
            $table->foreignId('pqr_id')->nullable()->constrained('sb_pqrs')->nullOnDelete();
            $table->string('standard', 50);
            $table->string('process', 10);
            $table->string('joint_type', 2); // BW | FW
            $table->string('material_group', 10);
            $table->decimal('thickness_min_mm', 8, 2);
            $table->decimal('thickness_max_mm', 8, 2);
            $table->json('positions');
            $table->string('consumable_classification', 100)->nullable();
            $table->foreignId('consumable_material_id')->nullable()->constrained('materials')->nullOnDelete();
            $table->smallInteger('preheat_min_c')->nullable();
            $table->smallInteger('interpass_max_c')->nullable();
            $table->decimal('heat_input_min', 6, 2)->nullable(); // kJ/mm
            $table->decimal('heat_input_max', 6, 2)->nullable();
            $table->string('shielding_gas', 50)->nullable();
            $table->string('class_approval', 100)->nullable();
            $table->string('status', 20)->default('draft'); // draft | approved | withdrawn
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['status', 'process']);
        });

        // 1:1 with a welding qualification; goes with it, never deleted on its own.
        Schema::create('sb_welder_scopes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_qualification_id')->unique()->constrained('sb_worker_qualifications')->cascadeOnDelete();
            $table->string('standard', 50);
            $table->string('process', 10);
            $table->string('joint_type', 2);
            $table->string('material_group', 10);
            $table->decimal('thickness_min_mm', 8, 2);
            $table->decimal('thickness_max_mm', 8, 2);
            $table->decimal('outside_diameter_min_mm', 8, 1)->nullable();
            $table->json('positions');
            $table->date('last_continuity_at')->nullable();
            $table->foreignId('continuity_confirmed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        // Every confirmation, so the six-monthly record survives the next one.
        Schema::create('sb_welder_continuity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('welder_scope_id')->constrained('sb_welder_scopes')->cascadeOnDelete();
            $table->date('confirmed_on');
            $table->foreignId('confirmed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX sb_pqrs_code_unique ON sb_pqrs (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_wps_revision_unique ON sb_wps (code, revision, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_welder_continuity');
        Schema::dropIfExists('sb_welder_scopes');
        Schema::dropIfExists('sb_wps');
        Schema::dropIfExists('sb_pqrs');
    }
};
