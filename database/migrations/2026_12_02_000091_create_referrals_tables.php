<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 9 – a person sent to a Feature 8 partner service, followed until the partner reports back.
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                       // REF-00001
            $table->foreignId('partner_service_id')->constrained()->restrictOnDelete();
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('block_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('grievance_id')->nullable()->index(); // Feature 11 case this came from (soft link)
            $table->string('person_name', 120);
            $table->unsignedTinyInteger('person_age')->nullable();
            $table->string('person_sex', 10)->nullable();
            $table->string('contact', 60)->nullable();
            $table->string('urgency', 20);
            $table->text('reason');
            $table->boolean('consent_given')->default(false);           // consent to share the person's data with the partner
            $table->timestamp('consent_recorded_at')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('referred_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('referred_at');
            $table->timestamp('feedback_due_at');
            $table->timestamp('answered_at')->nullable();              // partner accepted or declined
            $table->timestamp('service_started_at')->nullable();
            $table->text('partner_feedback')->nullable();
            $table->text('outcome')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'feedback_due_at']);
        });

        Schema::create('referral_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->string('note', 2000)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_events');
        Schema::dropIfExists('referrals');
    }
};
