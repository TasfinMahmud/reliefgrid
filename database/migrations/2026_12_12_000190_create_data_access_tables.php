<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 19 – who opened which personal record, when. One row per logged page view.
        Schema::create('data_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('route', 80)->index();
            $table->string('action', 80);                          // human label of the route at the time
            $table->string('subject_type', 60)->nullable()->index(); // model base name: Household, Grievance…
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 40)->nullable();       // the record's code (never a name)
            $table->boolean('sensitive')->default(false)->index();
            $table->boolean('export')->default(false);
            $table->string('ip', 45)->nullable();
            $table->timestamp('accessed_at')->index();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'accessed_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        // A pattern a manager should look at: one row per user, rule and time window.
        Schema::create('data_access_flags', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                  // AF-0001
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rule', 30)->index();                   // bulk | off_hours | sensitive_volume | export
            $table->timestamp('window_start');
            $table->timestamp('window_end');
            $table->unsignedInteger('records');                    // distinct records in the window
            $table->json('details');                               // sample of subject labels, routes, counts
            $table->string('status', 20)->default('open')->index(); // open | justified | escalated | dismissed
            $table->timestamp('detected_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'rule', 'window_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_access_flags');
        Schema::dropIfExists('data_access_logs');
    }
};
