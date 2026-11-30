<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 15 – terrain of each block (changes rarely).
        Schema::create('block_risk_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('slope_degrees', 5, 2)->default(0);
            $table->decimal('height_above_stream_m', 7, 2)->nullable();
            $table->unsignedInteger('distance_to_stream_m')->nullable();
            $table->string('drainage', 10)->default('fair');          // good | fair | poor
            $table->string('vegetation_cover', 10)->default('moderate'); // dense | moderate | sparse
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Feature 15 – daily rainfall per block (rain gauge or manual reading).
        Schema::create('rainfall_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained()->cascadeOnDelete();
            $table->date('reading_date');
            $table->decimal('rainfall_mm', 6, 1);
            $table->string('source', 20)->default('gauge'); // gauge | manual
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['block_id', 'reading_date']);
        });

        // Feature 15 – every computed score is kept, with the drivers that produced it.
        Schema::create('block_risk_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('block_id')->constrained()->cascadeOnDelete();
            $table->decimal('flood_score', 5, 1);
            $table->decimal('landslide_score', 5, 1);
            $table->decimal('overall_score', 5, 1);
            $table->string('tier', 10)->index();
            $table->json('drivers');
            $table->json('inputs');
            $table->timestamp('computed_at');
            $table->foreignId('computed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['block_id', 'computed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('block_risk_scores');
        Schema::dropIfExists('rainfall_readings');
        Schema::dropIfExists('block_risk_profiles');
    }
};
