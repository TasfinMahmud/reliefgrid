<?php

namespace Tests\Feature;

use App\Enums\RiskTier;
use App\Models\Block;
use App\Models\BlockRiskProfile;
use App\Models\BlockRiskScore;
use App\Models\Household;
use App\Models\Incident;
use App\Models\RainfallReading;
use App\Models\User;
use App\Services\RiskScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature 15 – Risk scoring by block.
 */
class RiskScoringTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private Block $hill;

    private Block $river;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->hill = Block::factory()->create(['code' => 'B-01', 'name' => 'Hillside']);
        $this->river = Block::factory()->create(['code' => 'B-03', 'name' => 'Riverside']);

        BlockRiskProfile::create(['block_id' => $this->hill->id, 'slope_degrees' => 35, 'height_above_stream_m' => 30, 'distance_to_stream_m' => 800, 'drainage' => 'good', 'vegetation_cover' => 'sparse']);
        BlockRiskProfile::create(['block_id' => $this->river->id, 'slope_degrees' => 4, 'height_above_stream_m' => 1.5, 'distance_to_stream_m' => 60, 'drainage' => 'poor', 'vegetation_cover' => 'dense']);
    }

    private function service(): RiskScoringService
    {
        return app(RiskScoringService::class);
    }

    private function incident(Block $block, string $hazard, int $monthsAgo = 2): void
    {
        Incident::create([
            'code' => Incident::nextCode(), 'block_id' => $block->id, 'hazard_type' => $hazard, 'title' => ucfirst($hazard),
            'description' => 'Recorded for the risk test', 'occurred_at' => now()->subMonths($monthsAgo), 'status' => 'closed', 'reported_by' => $this->field->id,
        ]);
    }

    public function test_score_is_the_sum_of_explained_drivers(): void
    {
        $result = $this->service()->score([
            'rain_mm' => 75, 'rain_window_days' => 3, 'slope_degrees' => 20.0, 'height_above_stream_m' => 4.0, 'distance_to_stream_m' => 250,
            'drainage' => 'fair', 'vegetation_cover' => 'moderate', 'landslide_incidents' => 1, 'flood_incidents' => 0, 'history_months' => 24, 'has_profile' => true,
        ]);

        // Landslide: rain 75/150×35 = 17.5, slope (20−5)/30×30 = 15, vegetation 7, history 7 → 46.5
        $this->assertEquals(46.5, $result['landslide']);
        // Flood: rain 17.5, low-lying (<5 m) 12, near stream (<300 m) 8, drainage fair 5, history 0 → 42.5
        $this->assertEquals(42.5, $result['flood']);
        $this->assertSame(RiskTier::Moderate, $result['tier']);

        $landslide = collect($result['drivers'])->where('hazard', 'landslide');
        $this->assertEquals($result['landslide'], round($landslide->sum('points'), 1));
        $this->assertSame(['Rainfall', 'Slope', 'Vegetation cover', 'Landslide history'], $landslide->pluck('factor')->all());
    }

    public function test_tiers_follow_the_configured_thresholds(): void
    {
        $this->assertSame(RiskTier::Low, RiskTier::fromScore(29.9));
        $this->assertSame(RiskTier::Moderate, RiskTier::fromScore(30));
        $this->assertSame(RiskTier::High, RiskTier::fromScore(50));
        $this->assertSame(RiskTier::Severe, RiskTier::fromScore(70));
    }

    public function test_heavy_rain_on_a_steep_block_raises_its_landslide_tier(): void
    {
        $before = $this->service()->compute($this->hill);
        $this->assertEquals(45, $before->landslide_score); // slope 30 + sparse vegetation 15
        $this->assertSame(RiskTier::Moderate, $before->tier);

        $this->actingAs($this->field)->post('/risk/rainfall', [
            'reading_date' => now()->toDateString(), 'source' => 'gauge', 'rainfall' => [$this->hill->id => 120],
        ])->assertRedirect('/risk');

        $after = BlockRiskScore::where('block_id', $this->hill->id)->latest('id')->first();
        $this->assertEquals(73, $after->landslide_score); // + 120/150×35 = 28
        $this->assertSame(RiskTier::Severe, $after->tier);
        $this->assertSame(2, BlockRiskScore::where('block_id', $this->hill->id)->count()); // history kept
    }

    public function test_incident_history_and_terrain_drive_the_flood_score(): void
    {
        $this->incident($this->river, 'flood');
        $this->incident($this->river, 'flood', 6);
        $this->incident($this->river, 'flood', 30); // outside the 24-month window
        $this->incident($this->river, 'landslide');

        $score = $this->service()->compute($this->river);
        $flood = collect($score->drivers)->where('hazard', 'flood')->keyBy('factor');

        $this->assertEquals(14, $flood['Flood history']['points']);
        $this->assertEquals(20, $flood['Low-lying ground']['points']);
        $this->assertEquals(15, $flood['Distance to stream']['points']);
        $this->assertEquals(10, $flood['Drainage']['points']);
        $this->assertEquals(59, $score->flood_score);
        $this->assertSame(RiskTier::High, $score->tier);
    }

    public function test_rainfall_window_only_counts_recent_days(): void
    {
        RainfallReading::create(['block_id' => $this->river->id, 'reading_date' => now()->toDateString(), 'rainfall_mm' => 30]);
        RainfallReading::create(['block_id' => $this->river->id, 'reading_date' => now()->subDays(2)->toDateString(), 'rainfall_mm' => 20]);
        RainfallReading::create(['block_id' => $this->river->id, 'reading_date' => now()->subDays(3)->toDateString(), 'rainfall_mm' => 500]); // too old

        $this->assertEquals(50, $this->service()->inputs($this->river)['rain_mm']);
    }

    public function test_rainfall_and_terrain_validation_and_permissions(): void
    {
        $this->actingAs($this->field)->post('/risk/rainfall', ['reading_date' => now()->addDay()->toDateString(), 'source' => 'gauge', 'rainfall' => [$this->hill->id => 10]])
            ->assertSessionHasErrors('reading_date');
        $this->actingAs($this->field)->post('/risk/rainfall', ['reading_date' => now()->toDateString(), 'source' => 'gauge', 'rainfall' => [$this->hill->id => -5]])
            ->assertSessionHasErrors('rainfall.'.$this->hill->id);
        $this->actingAs($this->field)->post('/risk/rainfall', ['reading_date' => now()->toDateString(), 'source' => 'gauge', 'rainfall' => [$this->hill->id => '']])
            ->assertSessionHasErrors('rainfall');

        $warehouse = User::factory()->warehouseOfficer()->create();
        $this->actingAs($warehouse)->get('/risk/rainfall')->assertForbidden();
        $this->actingAs($this->field)->post('/risk/recompute')->assertForbidden();
        $this->actingAs($this->coordinator)->post('/risk/recompute')->assertRedirect('/risk');
        $this->assertSame(2, BlockRiskScore::count());

        // Re-entering the same day corrects the reading instead of adding a second one.
        $this->actingAs($this->field)->post('/risk/rainfall', ['reading_date' => now()->toDateString(), 'source' => 'gauge', 'rainfall' => [$this->hill->id => 10]]);
        $this->actingAs($this->field)->post('/risk/rainfall', ['reading_date' => now()->toDateString(), 'source' => 'gauge', 'rainfall' => [$this->hill->id => 12]]);
        $this->assertSame(1, RainfallReading::count());
        $this->assertEquals(12, RainfallReading::first()->rainfall_mm);
    }

    public function test_updating_terrain_rescores_the_block(): void
    {
        $this->actingAs($this->field)->post("/risk/blocks/{$this->river->id}/profile", [
            'slope_degrees' => 4, 'height_above_stream_m' => 12, 'distance_to_stream_m' => 500, 'drainage' => 'good', 'vegetation_cover' => 'dense',
        ])->assertSessionHasNoErrors();

        $score = BlockRiskScore::where('block_id', $this->river->id)->latest('id')->first();
        $this->assertEquals(0, $score->flood_score);
        $this->assertSame(RiskTier::Low, $score->tier);
    }

    public function test_repair_queue_is_ordered_by_block_tier_then_severity(): void
    {
        if (! Schema::hasTable('shelter_repair_requests')) {
            $this->markTestSkipped('Feature 12 (shelter repairs) is not installed.');
        }
        $class = 'App\\Models\\ShelterRepairRequest';
        RainfallReading::create(['block_id' => $this->hill->id, 'reading_date' => now()->toDateString(), 'rainfall_mm' => 120]);
        $this->assertSame(RiskTier::Severe, $this->service()->compute($this->hill)->tier);
        $this->assertSame(RiskTier::Moderate, $this->service()->compute($this->river)->tier);
        $make = function (Block $block, string $severity, string $code) use ($class) {
            $household = Household::factory()->create(['block_id' => $block->id]);
            $class::forceCreate(['code' => $code, 'household_id' => $household->id, 'block_id' => $block->id, 'damage_type' => 'roof',
                'severity' => $severity, 'description' => 'Roof damaged', 'status' => 'submitted', 'reported_by' => $this->field->id]);
        };
        $make($this->river, 'critical', 'SR-1');
        $make($this->hill, 'minor', 'SR-2');
        $make($this->hill, 'major', 'SR-3');

        $queue = $this->service()->repairQueue()->map(fn ($row) => $row['request']->code)->all();
        $this->assertSame(['SR-3', 'SR-2', 'SR-1'], $queue);
    }

    public function test_risk_pages_render(): void
    {
        $this->service()->computeAll();

        $this->actingAs($this->field)->get('/risk')->assertOk()->assertSee('B-01')->assertSee('Slope');
        $this->actingAs($this->field)->get("/risk/blocks/{$this->hill->id}")->assertOk()->assertSee('Landslide score')->assertSee('Vegetation cover');
        $this->actingAs($this->field)->get('/risk/priorities')->assertOk()->assertSee('Pre-positioning order');
        $this->actingAs($this->field)->get('/risk/rainfall')->assertOk();
        $this->actingAs($this->coordinator)->get('/dashboard')->assertOk()->assertSee('Highest-risk blocks');
        $this->artisan('risk:recompute')->assertSuccessful();
    }
}
