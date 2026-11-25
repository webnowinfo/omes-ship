<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shipyard workforce (docs/shipbuilding §2.3): trades, a shipyard profile per
 * worker, qualification types and the qualifications workers hold.
 *
 * In the shipbuilding namespace on purpose: upstream ships crews, skills and
 * personnel classes as an optional module that this copy does not have, and
 * tables of our own called `crews` or `skills` would collide with it the day
 * it is installed.
 *
 * Unique codes are partial (`WHERE deleted_at IS NULL`) so a code frees up
 * after a soft delete; COALESCE keeps single-tenant installs (tenant_id NULL)
 * covered, where a plain unique would treat every NULL tenant as distinct.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sb_trades', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('sb_qualification_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50);
            $table->string('name');
            $table->string('category', 20);
            $table->unsignedSmallInteger('default_validity_months')->nullable();
            $table->unsignedSmallInteger('warning_days')->default(30);
            $table->boolean('requires_document')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        // 1:1 shipyard extension of `workers`. Edited, never deleted on its own:
        // clearing the fields is how a worker leaves a trade.
        Schema::create('sb_worker_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->unique()->constrained('workers')->cascadeOnDelete();
            $table->foreignId('trade_id')->nullable()->constrained('sb_trades')->nullOnDelete();
            $table->foreignId('contractor_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('badge_no', 50)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('sb_worker_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained('workers')->cascadeOnDelete();
            $table->foreignId('qualification_type_id')->constrained('sb_qualification_types')->cascadeOnDelete();
            $table->string('certificate_no', 100)->nullable();
            $table->string('issued_by')->nullable();
            $table->date('issued_at');
            $table->date('expires_at')->nullable();
            $table->text('notes')->nullable();
            // The certificate scan. Kept as a column rather than looked up by
            // entity, so "missing document" is a plain NULL check in SQL.
            $table->foreignId('certificate_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['worker_id', 'qualification_type_id']);
            $table->index('expires_at');
        });

        DB::statement('CREATE UNIQUE INDEX sb_trades_code_unique ON sb_trades (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_qualification_types_code_unique ON sb_qualification_types (code, COALESCE(tenant_id, 0)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX sb_worker_profiles_badge_unique ON sb_worker_profiles (badge_no, COALESCE(tenant_id, 0)) WHERE badge_no IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('sb_worker_qualifications');
        Schema::dropIfExists('sb_worker_profiles');
        Schema::dropIfExists('sb_qualification_types');
        Schema::dropIfExists('sb_trades');
    }
};
