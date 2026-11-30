<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 11 – a complaint or piece of feedback followed until a response reaches the complainant.
        Schema::create('grievances', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('channel', 30);
            $table->string('language', 10)->default('bn');
            $table->string('category', 30)->index();
            $table->string('urgency', 20);
            $table->string('subject', 150);
            $table->text('description');
            $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('block_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('anonymous')->default(false);
            $table->string('complainant_name', 120)->nullable();
            $table->string('complainant_contact', 60)->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at');
            $table->timestamp('due_at')->index();          // service-level deadline for a response
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->unsignedTinyInteger('escalation_level')->default(0);
            $table->timestamp('escalated_at')->nullable();
            $table->text('response_text')->nullable();
            $table->string('response_channel', 30)->nullable();
            $table->timestamp('response_delivered_at')->nullable();
            $table->foreignId('response_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('closure_note')->nullable();
            $table->timestamps();
        });

        // Append-only, timestamped trail of everything done on a case.
        Schema::create('grievance_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grievance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = system (automatic escalation)
            $table->string('type', 30);
            $table->text('note');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grievance_actions');
        Schema::dropIfExists('grievances');
    }
};
