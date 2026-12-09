<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 4 – a possible duplicate pair or an anomaly waiting for a reviewer.
        // `fingerprint` identifies the finding (dup:<low id>:<high id> or anomaly:<id>:<rule>),
        // so a rescan updates the existing flag instead of raising it again.
        Schema::create('household_review_flags', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 60)->unique();
            $table->string('type', 20);                           // duplicate | anomaly
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_household_id')->nullable()->constrained('households')->cascadeOnDelete();
            $table->string('rule', 40)->nullable();               // anomaly rule key
            $table->decimal('score', 5, 1)->default(0);           // duplicate score 0–100
            $table->json('signals');                              // [{signal, detail, points}]
            $table->string('status', 20)->default('pending');     // pending | confirmed | dismissed | cleared
            $table->timestamp('detected_at');
            $table->timestamp('last_seen_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 1000)->nullable();
            $table->string('resolution', 200)->nullable();        // what the reviewer did
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index('household_id');
            $table->index('related_household_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_review_flags');
    }
};
