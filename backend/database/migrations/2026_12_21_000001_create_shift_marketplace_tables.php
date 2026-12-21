<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_marketplace_offers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('kind', 24);
            $table->foreignId('owner_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('shift_occurrence_id')->constrained('shift_occurrences')->restrictOnDelete();
            $table->string('place_key', 128);
            $table->string('state', 16)->default('open');
            $table->timestampTz('deadline_at');
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['owner_employee_id', 'state']);
            $table->index(['state', 'deadline_at']);
        });
        DB::statement("ALTER TABLE shift_marketplace_offers ADD CONSTRAINT shift_marketplace_offers_kind_check CHECK (kind IN ('open_swap', 'illness_transfer'))");
        DB::statement("ALTER TABLE shift_marketplace_offers ADD CONSTRAINT shift_marketplace_offers_state_check CHECK (state IN ('open', 'reserved', 'cancelled', 'closed', 'expired'))");
        DB::statement("CREATE UNIQUE INDEX shift_marketplace_active_offer_place_unique ON shift_marketplace_offers (shift_occurrence_id, place_key) WHERE state IN ('open', 'reserved')");

        Schema::create('shift_marketplace_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('offer_id')->nullable()->constrained('shift_marketplace_offers')->restrictOnDelete();
            $table->string('kind', 24);
            $table->foreignId('owner_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('proposer_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('recipient_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('state', 24);
            $table->timestampTz('deadline_at');
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('submitted_at');
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('manual_review_required')->default(false);
            $table->text('invalidation_reason')->nullable();
            $table->timestampTz('invalidated_at')->nullable();
            $table->timestampsTz();
            $table->index(['owner_employee_id', 'state']);
            $table->index(['proposer_employee_id', 'state']);
            $table->index(['recipient_employee_id', 'state']);
            $table->index(['state', 'deadline_at']);
        });
        DB::statement("ALTER TABLE shift_marketplace_requests ADD CONSTRAINT shift_marketplace_requests_kind_check CHECK (kind IN ('named_swap', 'open_swap', 'illness_transfer', 'chain_swap'))");
        DB::statement("ALTER TABLE shift_marketplace_requests ADD CONSTRAINT shift_marketplace_requests_state_check CHECK (state IN ('awaiting_recipient', 'awaiting_participants', 'awaiting_owner', 'pending_approval', 'approved', 'rejected', 'cancelled', 'withdrawn', 'expired', 'invalid'))");
        DB::statement("CREATE UNIQUE INDEX shift_marketplace_one_active_proposal_per_offer ON shift_marketplace_requests (offer_id) WHERE offer_id IS NOT NULL AND state IN ('awaiting_owner', 'pending_approval')");

        Schema::create('shift_marketplace_request_participants', function (Blueprint $table): void {
            $table->foreignUuid('request_id')->constrained('shift_marketplace_requests')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('role', 16);
            $table->string('consent', 16);
            $table->timestampTz('consented_at')->nullable();
            $table->timestampsTz();
            $table->primary(['request_id', 'employee_id']);
        });
        DB::statement("ALTER TABLE shift_marketplace_request_participants ADD CONSTRAINT shift_marketplace_participant_role_check CHECK (role IN ('owner', 'recipient', 'proposer', 'participant'))");
        DB::statement("ALTER TABLE shift_marketplace_request_participants ADD CONSTRAINT shift_marketplace_participant_consent_check CHECK (consent IN ('pending', 'accepted'))");

        Schema::create('shift_marketplace_request_legs', function (Blueprint $table): void {
            $table->foreignUuid('request_id')->constrained('shift_marketplace_requests')->cascadeOnDelete();
            $table->unsignedSmallInteger('leg_number');
            $table->foreignId('shift_occurrence_id')->constrained('shift_occurrences')->restrictOnDelete();
            $table->string('place_key', 128);
            $table->foreignId('from_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('to_employee_id')->constrained('employees')->restrictOnDelete();
            $table->primary(['request_id', 'leg_number']);
            $table->unique(['request_id', 'shift_occurrence_id', 'place_key']);
        });
        DB::statement('ALTER TABLE shift_marketplace_request_legs ADD CONSTRAINT shift_marketplace_leg_distinct_employee_check CHECK (from_employee_id <> to_employee_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_marketplace_request_legs');
        Schema::dropIfExists('shift_marketplace_request_participants');
        Schema::dropIfExists('shift_marketplace_requests');
        Schema::dropIfExists('shift_marketplace_offers');
    }
};
