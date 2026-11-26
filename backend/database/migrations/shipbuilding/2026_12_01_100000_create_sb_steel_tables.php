<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2B-b (docs/shipbuilding §4.2): steel specifications on materials and
 * heat/certificate details on material lots, both 1:1 extensions so no core
 * column changes meaning.
 *
 * `required_certificate` is the minimum EN 10204 inspection document a lot of
 * that steel must come with before it may be released (2.2 < 3.1 < 3.2);
 * null means the grade needs none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_steel_specs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
            $table->string('form', 20); // plate | profile | pipe | bar
            $table->string('grade', 30); // A, AH36, DH36, EH36, S355, P235GH, …
            $table->decimal('thickness_mm', 8, 2)->nullable();
            $table->decimal('std_width_mm', 10, 1)->nullable();
            $table->decimal('std_length_mm', 10, 1)->nullable();
            $table->string('profile_designation', 50)->nullable(); // HP 200x10, L 150x90x10
            $table->string('required_certificate', 3)->nullable(); // 2.2 | 3.1 | 3.2
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index('grade');
        });

        // One live spec per material (a soft-deleted one does not block a new one).
        \Illuminate\Support\Facades\DB::statement('CREATE UNIQUE INDEX sb_steel_specs_material_unique ON sb_steel_specs (material_id) WHERE deleted_at IS NULL');

        // 1:1 with a lot; edited, never deleted on its own — it goes with the lot.
        Schema::create('sb_steel_lot_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_lot_id')->unique()->constrained('material_lots')->cascadeOnDelete();
            $table->string('heat_no', 50)->nullable();
            $table->string('certificate_type', 3)->nullable(); // 2.2 | 3.1 | 3.2
            $table->string('certificate_no', 100)->nullable();
            $table->foreignId('certificate_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->string('class_stamp', 100)->nullable();
            $table->string('plate_no', 50)->nullable();
            $table->decimal('actual_thickness_mm', 8, 2)->nullable();
            $table->decimal('actual_width_mm', 10, 1)->nullable();
            $table->decimal('actual_length_mm', 10, 1)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index('heat_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_steel_lot_details');
        Schema::dropIfExists('sb_steel_specs');
    }
};
