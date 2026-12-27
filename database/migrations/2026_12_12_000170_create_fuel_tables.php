<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 17 – a household enrolled in the clean fuel (LPG) programme.
        Schema::create('fuel_enrolments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                       // FE-00001
            $table->foreignId('household_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('block_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('cylinder_size_kg');
            $table->unsignedSmallInteger('refill_interval_days');
            $table->string('stove_serial', 40)->nullable();
            $table->string('current_cylinder_serial', 40)->nullable();
            $table->string('status', 20)->default('active')->index();   // active | suspended | exited
            $table->timestamp('enrolled_at');
            $table->foreignId('enrolled_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('last_refill_at')->nullable();
            $table->unsignedSmallInteger('refill_count')->default(0);
            $table->unsignedSmallInteger('early_refill_count')->default(0);
            $table->timestamp('last_safety_check_at')->nullable();
            $table->string('safety_check_result', 20)->nullable();       // ok | issues
            $table->string('safety_notes', 500)->nullable();
            $table->string('exit_reason', 500)->nullable();
            $table->timestamp('exited_at')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        // Every handover: starter kit, refill, cylinder return, exchange of a faulty cylinder.
        Schema::create('fuel_distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuel_enrolment_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                                 // starter_kit | refill | return | exchange
            $table->string('cylinder_serial_out', 40)->nullable();      // cylinder handed to the household
            $table->string('cylinder_serial_in', 40)->nullable();       // empty / faulty cylinder taken back
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained()->nullOnDelete(); // Feature 5 ledger line
            $table->unsignedSmallInteger('days_since_last')->nullable();
            $table->boolean('early')->default(false);
            $table->string('reason', 500)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('distributed_at');
            $table->foreignId('distributed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['fuel_enrolment_id', 'distributed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_distributions');
        Schema::dropIfExists('fuel_enrolments');
    }
};
