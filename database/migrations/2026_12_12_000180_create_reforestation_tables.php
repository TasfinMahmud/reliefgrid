<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 18 – a plot of land being planted (slopes, woodlots, home gardens).
        Schema::create('reforestation_plots', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                        // RP-001
            $table->foreignId('block_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('purpose', 30);
            $table->decimal('area_ha', 8, 2);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('target_seedlings')->nullable();
            $table->unsignedBigInteger('partner_id')->nullable()->index(); // Feature 8 partner (soft link)
            $table->string('managed_by', 120)->nullable();              // committee / partner name
            $table->string('status', 20)->default('planned')->index();   // planned | planted | established | closed
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // Each planting day: species and number of seedlings.
        Schema::create('planting_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reforestation_plot_id')->constrained()->cascadeOnDelete();
            $table->date('planted_on');
            $table->string('species', 120);
            $table->unsignedInteger('seedlings');
            $table->string('source', 120)->nullable();                   // nursery
            $table->unsignedSmallInteger('participants')->nullable();   // households / volunteers who planted
            $table->foreignId('planted_by')->constrained('users')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        // Survival surveys: a sample is counted, the share alive is the survival rate.
        Schema::create('survival_surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reforestation_plot_id')->constrained()->cascadeOnDelete();
            $table->date('surveyed_on');
            $table->unsignedInteger('sampled');
            $table->unsignedInteger('alive');
            $table->decimal('survival_pct', 5, 1);
            $table->decimal('avg_height_cm', 6, 1)->nullable();
            $table->json('issues');                                      // keys of config('reforestation.issues')
            $table->string('action_needed', 20)->default('none');
            $table->foreignId('surveyed_by')->constrained('users')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['reforestation_plot_id', 'surveyed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survival_surveys');
        Schema::dropIfExists('planting_records');
        Schema::dropIfExists('reforestation_plots');
    }
};
