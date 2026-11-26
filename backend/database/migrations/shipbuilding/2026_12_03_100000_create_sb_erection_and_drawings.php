<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B-d (docs/shipbuilding §4.8): the erection sequence and the drawing
 * register with its change impact.
 *
 * Erection: each erection unit gets its place in the sequence, the berth or
 * dock it is erected on and the crane that lifts it.
 *
 * Drawings: a register of the project's drawing revisions. Core
 * EngineeringDocument only attaches to a fixed list of core owners and has no
 * drawing number, so the register is its own table; the drawing file itself
 * is an Attachment. Releasing a revision flags the parts still on an older
 * one (`sb_parts.revision_flag_at`, and `revision_flag_rev` says which
 * revision flagged them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sb_hull_units', function (Blueprint $table) {
            $table->unsignedInteger('erection_seq')->nullable()->after('status');
            $table->foreignId('erection_facility_id')->nullable()->after('erection_seq')->constrained('sb_facilities')->nullOnDelete();
            $table->foreignId('erection_crane_id')->nullable()->after('erection_facility_id')->constrained('sb_facilities')->nullOnDelete();
        });

        Schema::table('sb_parts', function (Blueprint $table) {
            $table->string('revision_flag_rev', 20)->nullable()->after('revision_flag_at');
        });

        Schema::create('sb_drawings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->foreignId('hull_unit_id')->nullable()->constrained('sb_hull_units')->nullOnDelete();
            $table->string('drawing_no', 80);
            $table->string('revision', 20);
            $table->string('title')->nullable();
            $table->string('status', 20)->default('draft'); // draft | released | superseded
            $table->dateTime('released_at')->nullable();
            $table->foreignId('released_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['project_id', 'drawing_no']);
        });

        DB::statement('CREATE UNIQUE INDEX sb_drawings_revision_unique ON sb_drawings (project_id, drawing_no, revision) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_drawings');
        Schema::table('sb_parts', function (Blueprint $table) {
            $table->dropColumn('revision_flag_rev');
        });
        Schema::table('sb_hull_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('erection_crane_id');
            $table->dropConstrainedForeignId('erection_facility_id');
            $table->dropColumn('erection_seq');
        });
    }
};
