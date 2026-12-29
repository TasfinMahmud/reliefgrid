<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 10 – a raw complaint (SMS, hotline note, help-desk slip) with the triage suggestion
        // and the reviewer's final decision. Converted complaints link to a Feature 11 grievance.
        Schema::create('complaint_intakes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                       // CI-00001
            $table->string('channel', 30);
            $table->string('sender', 60)->nullable();                   // phone number or identifier, if any
            $table->text('raw_text');
            $table->timestamp('received_at');
            $table->foreignId('logged_by')->constrained('users')->restrictOnDelete();

            // Suggestion
            $table->string('language', 10)->default('unknown');         // bn | bn-latn | en | mixed | unknown
            $table->string('suggested_category', 30)->nullable();
            $table->string('suggested_urgency', 20)->nullable();
            $table->boolean('sensitive')->default(false);
            $table->foreignId('suggested_block_id')->nullable()->constrained('blocks')->nullOnDelete();
            $table->unsignedTinyInteger('confidence')->default(0);     // 0–100
            $table->json('analysis');                                   // scores, matched keywords, method
            $table->foreignId('repeat_of_id')->nullable()->constrained('complaint_intakes')->nullOnDelete();

            // Decision
            $table->string('status', 20)->default('new')->index();
            $table->string('final_category', 30)->nullable();
            $table->string('final_urgency', 20)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('grievance_id')->nullable()->index(); // Feature 11 (soft link)
            $table->string('decision_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['status', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_intakes');
    }
};
