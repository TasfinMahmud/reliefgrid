<?php

namespace Tests\Feature;

use App\Enums\PlotStatus;
use App\Models\Block;
use App\Models\BlockRiskProfile;
use App\Models\ReforestationPlot;
use App\Models\User;
use App\Services\ReforestationService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Features\Feature18ReforestationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Feature 18 – Reforestation tracking.
 */
class ReforestationTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private User $warehouse;

    private Block $block;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->warehouse = User::factory()->warehouseOfficer()->create();
        $this->block = Block::factory()->create(['code' => 'B-01']);
    }

    private function service(): ReforestationService
    {
        return app(ReforestationService::class);
    }

    private function plot(array $attributes = []): ReforestationPlot
    {
        return $this->service()->createPlot($attributes + ['block_id' => $this->block->id, 'name' => 'Slope above row C', 'purpose' => 'slope_stabilisation', 'area_ha' => 1.2, 'target_seedlings' => 1000], $this->coordinator);
    }

    public function test_a_planting_moves_the_plot_from_planned_to_planted_and_adds_up_seedlings(): void
    {
        $plot = $this->plot();
        $this->assertSame('RP-001', $plot->code);
        $this->assertSame(PlotStatus::Planned, $plot->status);

        $this->service()->recordPlanting($plot, ['planted_on' => now()->subDays(10)->toDateString(), 'species' => 'Vetiver grass', 'seedlings' => 600], $this->field);
        $this->service()->recordPlanting($plot, ['planted_on' => now()->subDays(9)->toDateString(), 'species' => 'Acacia', 'seedlings' => 150], $this->field);

        $plot->refresh();
        $this->assertSame(PlotStatus::Planted, $plot->status);
        $this->assertSame(750, $plot->seedlingsPlanted());
        $this->assertSame(75, $plot->targetProgressPct());
        $this->assertSame(750, $plot->seedlingsAlive(), 'before any survey every seedling counts as alive');
    }

    public function test_survival_rate_is_alive_over_sampled_and_a_low_rate_flags_replanting(): void
    {
        $plot = $this->plot();
        $this->service()->recordPlanting($plot, ['planted_on' => now()->subDays(100)->toDateString(), 'species' => 'Vetiver grass', 'seedlings' => 1000], $this->field);

        $survey = $this->service()->recordSurvey($plot->fresh(), ['surveyed_on' => now()->toDateString(), 'sampled' => 200, 'alive' => 104, 'issues' => ['grazing', 'not-a-real-issue']], $this->field);

        $this->assertSame('52.0', (string) $survey->survival_pct);
        $this->assertSame('replant', $survey->action_needed, 'below the threshold the action defaults to replanting');
        $this->assertSame(['grazing'], $survey->issues, 'unknown issue keys are dropped');
        $plot->refresh();
        $this->assertTrue($plot->needsReplanting());
        $this->assertSame(520, $plot->seedlingsAlive());
        $this->assertContains($plot->id, $this->service()->needsAttention()->pluck('id')->all());
    }

    public function test_a_good_survey_long_enough_after_planting_marks_the_plot_established(): void
    {
        $plot = $this->plot();
        $this->service()->recordPlanting($plot, ['planted_on' => now()->subDays(200)->toDateString(), 'species' => 'Acacia', 'seedlings' => 500], $this->field);

        $early = $this->service()->recordSurvey($plot->fresh(), ['surveyed_on' => now()->subDays(100)->toDateString(), 'sampled' => 100, 'alive' => 90], $this->field);
        $this->assertSame(PlotStatus::Planted, $plot->fresh()->status, 'only 100 days after planting: still being followed up');
        $this->assertSame('none', $early->action_needed);

        $this->service()->recordSurvey($plot->fresh(), ['surveyed_on' => now()->toDateString(), 'sampled' => 100, 'alive' => 82], $this->field);
        $this->assertSame(PlotStatus::Established, $plot->fresh()->status);

        // Losing the trees later puts the plot back under follow-up.
        $this->service()->recordSurvey($plot->fresh(), ['surveyed_on' => now()->toDateString(), 'sampled' => 100, 'alive' => 30], $this->field);
        $this->assertSame(PlotStatus::Planted, $plot->fresh()->status);
    }

    public function test_a_survey_needs_a_planting_first_and_a_planted_plot_without_a_recent_survey_is_overdue(): void
    {
        $plot = $this->plot();
        try {
            $this->service()->recordSurvey($plot, ['sampled' => 10, 'alive' => 5], $this->field);
            $this->fail('A survey without a planting should be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('planting', $e->getMessage());
        }

        $this->service()->recordPlanting($plot, ['planted_on' => now()->subDays(120)->toDateString(), 'species' => 'Bamboo', 'seedlings' => 100], $this->field);
        $this->assertTrue($plot->fresh()->surveyOverdue(), '120 days without a survey is past the 90-day interval');

        $this->service()->recordSurvey($plot->fresh(), ['surveyed_on' => now()->subDays(5)->toDateString(), 'sampled' => 50, 'alive' => 40], $this->field);
        $this->assertFalse($plot->fresh()->surveyOverdue());
    }

    public function test_block_summary_weights_survival_by_seedlings_and_shows_the_vegetation_cover(): void
    {
        $a = $this->plot(['name' => 'A']);
        $b = $this->plot(['name' => 'B', 'purpose' => 'woodlot']);
        $this->service()->recordPlanting($a, ['planted_on' => now()->subDays(50)->toDateString(), 'species' => 'Vetiver', 'seedlings' => 900], $this->field);
        $this->service()->recordPlanting($b, ['planted_on' => now()->subDays(50)->toDateString(), 'species' => 'Acacia', 'seedlings' => 100], $this->field);
        $this->service()->recordSurvey($a->fresh(), ['sampled' => 100, 'alive' => 90], $this->field);
        $this->service()->recordSurvey($b->fresh(), ['sampled' => 100, 'alive' => 10], $this->field);

        if (class_exists(BlockRiskProfile::class) && Schema::hasTable('block_risk_profiles')) {
            BlockRiskProfile::create(['block_id' => $this->block->id, 'slope_degrees' => 25, 'drainage' => 'fair', 'vegetation_cover' => 'sparse']);
        }

        $row = $this->service()->byBlock()->firstWhere('block.id', $this->block->id);
        $this->assertSame(2, $row['plots']);
        $this->assertSame(1000, $row['planted']);
        $this->assertSame(820, $row['alive']);
        $this->assertSame(82.0, $row['survival'], '(90×900 + 10×100) ÷ 1000');
        $this->assertSame(1, $row['replant']);
        $this->assertSame(1, $row['slope']);
        if (Schema::hasTable('block_risk_profiles')) {
            $this->assertSame('sparse', $row['vegetation']);
        }
        $totals = $this->service()->totals();
        $this->assertSame(82.0, $totals['survival']);
        $this->assertSame(1, $totals['replant']);
    }

    public function test_field_officers_register_plots_and_record_plantings_and_surveys_through_the_pages(): void
    {
        $this->actingAs($this->field)->get(route('reforestation.create'))->assertOk();
        $this->actingAs($this->field)->post(route('reforestation.store'), ['block_id' => $this->block->id, 'name' => 'Woodlot behind the school', 'purpose' => 'woodlot', 'area_ha' => 0.8, 'target_seedlings' => 900])
            ->assertRedirect(route('reforestation.show', ReforestationPlot::first()));
        $plot = ReforestationPlot::first();

        $this->actingAs($this->field)->post(route('reforestation.planting', $plot), ['planted_on' => now()->toDateString(), 'species' => 'Acacia auriculiformis', 'seedlings' => 800, 'source' => 'Forest department', 'participants' => 20])
            ->assertRedirect(route('reforestation.show', $plot))->assertSessionHas('success');
        $this->actingAs($this->field)->post(route('reforestation.survey', $plot), ['surveyed_on' => now()->toDateString(), 'sampled' => 120, 'alive' => 130])
            ->assertSessionHasErrors('alive');
        $this->actingAs($this->field)->post(route('reforestation.survey', $plot), ['surveyed_on' => now()->toDateString(), 'sampled' => 120, 'alive' => 102, 'issues' => ['pests'], 'avg_height_cm' => 60])
            ->assertRedirect(route('reforestation.show', $plot));

        $this->actingAs($this->field)->get(route('reforestation.show', $plot))->assertOk()->assertSee('85.0%')->assertSee('Pests / disease');
        $this->actingAs($this->field)->get(route('reforestation.index'))->assertOk()->assertSee('Woodlot behind the school')->assertSee('RP-001');
    }

    public function test_warehouse_officers_can_look_but_not_record_and_only_managers_close_plots(): void
    {
        $plot = $this->plot();
        $this->actingAs($this->warehouse)->get(route('reforestation.show', $plot))->assertOk();
        $this->actingAs($this->warehouse)->post(route('reforestation.planting', $plot), ['planted_on' => now()->toDateString(), 'species' => 'Mango', 'seedlings' => 10])->assertForbidden();
        $this->actingAs($this->field)->post(route('reforestation.close', $plot), ['reason' => 'land reclaimed'])->assertForbidden();

        $this->actingAs($this->coordinator)->post(route('reforestation.close', $plot), ['reason' => 'land reclaimed'])->assertRedirect(route('reforestation.show', $plot));
        $this->assertSame(PlotStatus::Closed, $plot->fresh()->status);
        $this->assertStringContainsString('land reclaimed', $plot->fresh()->notes);
        $this->assertSame(0, $this->service()->totals()['open']);

        $this->actingAs($this->field)->post(route('reforestation.planting', $plot), ['planted_on' => now()->toDateString(), 'species' => 'Mango', 'seedlings' => 10])->assertSessionHasErrors('seedlings');
        $this->actingAs($this->coordinator)->post(route('reforestation.reopen', $plot))->assertRedirect();
        $this->assertSame(PlotStatus::Planned, $plot->fresh()->status);
    }

    public function test_the_dashboard_shows_the_reforestation_widget(): void
    {
        $plot = $this->plot();
        $this->service()->recordPlanting($plot, ['planted_on' => now()->subDays(100)->toDateString(), 'species' => 'Vetiver', 'seedlings' => 400], $this->field);
        $this->service()->recordSurvey($plot->fresh(), ['sampled' => 100, 'alive' => 40], $this->field);

        $this->actingAs($this->coordinator)->get(route('dashboard'))->assertOk()
            ->assertSee('Seedlings alive')->assertSee('Reforestation plots to visit')->assertSee('RP-001');
    }

    public function test_the_demo_seeder_is_idempotent_and_produces_plots_in_every_state(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(Feature18ReforestationSeeder::class);

        $plots = ReforestationPlot::all();
        $this->assertSame(7, $plots->count());
        $this->assertSame(1, $plots->where('status', PlotStatus::Planned)->count());
        $this->assertSame(2, $plots->where('status', PlotStatus::Established)->count());
        $this->assertSame(1, $plots->filter->needsReplanting()->count());
        $this->assertSame(1, $plots->filter->surveyOverdue()->count());
        $this->assertGreaterThan(0, $this->service()->totals()['survival']);
    }
}
