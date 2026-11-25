<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1c (docs/shipbuilding §3.2): the yard's facilities — docks, berths,
 * slipways, quays, assembly areas, cranes, shiplifts — and their bookings.
 *
 * Booking dates are whole days, stored from the start of the first to the end
 * of the last, like work packages. `hull_unit_id` (booking an area or a crane
 * for one block) arrives with the hull breakdown in Phase 2B; until then a
 * crane or shiplift booking states its load in `load_t`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_facilities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->string('kind', 30); // dry_dock | floating_dock | slipway | building_berth | quay | assembly_area | crane | shiplift
            $table->decimal('max_length_m', 8, 2)->nullable();
            $table->decimal('max_beam_m', 8, 2)->nullable();
            $table->decimal('max_draft_m', 8, 2)->nullable();
            $table->decimal('lift_capacity_t', 10, 2)->nullable();
            $table->decimal('floor_area_m2', 10, 2)->nullable();
            $table->foreignId('line_id')->nullable()->constrained('lines')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_facility_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('sb_facilities')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('sb_projects')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('tentative'); // tentative | confirmed | released
            $table->decimal('area_m2', 10, 2)->nullable(); // share of an assembly area
            $table->decimal('load_t', 10, 2)->nullable();  // heaviest lift, for cranes and shiplifts
            $table->string('purpose')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['facility_id', 'starts_at', 'ends_at']);
            $table->index('project_id');
        });

        DB::statement('CREATE UNIQUE INDEX sb_facilities_code_unique ON sb_facilities (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_facility_reservations');
        Schema::dropIfExists('sb_facilities');
    }
};
