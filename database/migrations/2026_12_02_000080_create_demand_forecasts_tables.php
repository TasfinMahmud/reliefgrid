<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feature 6 – one forecast run (all points, all items, one horizon) …
        Schema::create('demand_forecast_runs', function (Blueprint $table) {
            $table->id();
            $table->string('code', 12)->unique();                // FC-00001
            $table->unsignedSmallInteger('horizon_days');
            $table->string('method', 30)->default('holt');       // holt (local rules) | ml-service
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at');
            $table->json('summary');                             // {points, items, lines, shortfalls}
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        // … and its lines: one per distribution point and item.
        Schema::create('demand_forecast_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demand_forecast_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('distribution_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->json('history');                             // weekly handovers, oldest first [{week, qty}]
            $table->unsignedSmallInteger('weeks_with_history')->default(0);
            $table->decimal('weekly_rate', 12, 2)->default(0);   // smoothed level (per week)
            $table->decimal('trend', 12, 2)->default(0);         // smoothed trend (per week)
            $table->decimal('forecast_qty', 12, 2)->default(0);  // history-based demand for the horizon
            $table->decimal('planned_qty', 12, 2)->default(0);   // entitlements still to be collected
            $table->decimal('uplift_pct', 5, 1)->default(0);     // hazard alert uplift
            $table->decimal('recommended_qty', 12, 2)->default(0);
            $table->decimal('stock_available', 12, 2)->default(0);
            $table->decimal('shortfall', 12, 2)->default(0);
            $table->string('confidence', 10)->default('low');
            $table->json('drivers');                             // [{driver, detail}]
            $table->timestamps();

            $table->index(['demand_forecast_run_id', 'distribution_point_id'], 'forecast_lines_run_point_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demand_forecast_lines');
        Schema::dropIfExists('demand_forecast_runs');
    }
};
