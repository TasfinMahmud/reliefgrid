<?php

namespace Tests\Feature;

use App\Models\AssistanceCycle;
use App\Models\Block;
use App\Models\DemandForecastRun;
use App\Models\DistributionIssuance;
use App\Models\DistributionIssuanceLine;
use App\Models\DistributionPoint;
use App\Models\DistributionSession;
use App\Models\Entitlement;
use App\Models\HazardAlert;
use App\Models\Household;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DemandForecastService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature 6 – Demand forecasting per distribution point.
 */
class DemandForecastTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $warehouseOfficer;

    private User $coordinator;

    private Block $block;

    private Block $otherBlock;

    private Warehouse $warehouse;

    private DistributionPoint $point;

    private Item $rice;

    private Item $oil;

    private AssistanceCycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->warehouseOfficer = User::factory()->warehouseOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->block = Block::factory()->create(['code' => 'B-04']);
        $this->otherBlock = Block::factory()->create(['code' => 'B-01']);
        $this->warehouse = Warehouse::factory()->create(['code' => 'WH-MAIN', 'block_id' => $this->block->id]);
        $this->point = DistributionPoint::create(['code' => 'DP-1', 'name' => 'Market Road', 'block_id' => $this->block->id, 'warehouse_id' => $this->warehouse->id, 'is_active' => true]);
        $this->rice = Item::factory()->create(['code' => 'RICE', 'name' => 'Rice', 'unit' => 'kg']);
        $this->oil = Item::factory()->create(['code' => 'OIL', 'name' => 'Vegetable oil', 'unit' => 'litre']);
        $this->cycle = AssistanceCycle::create(['name' => 'Cycle', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonth()->toDateString(), 'status' => 'active']);
    }

    private function service(): DemandForecastService
    {
        return app(DemandForecastService::class);
    }

    private function household(Block $block, int $size = 4): Household
    {
        return Household::factory()->create(['block_id' => $block->id, 'household_size' => $size]);
    }

    private function entitle(Household $household, Item $item, float $qty): Entitlement
    {
        return Entitlement::create(['assistance_cycle_id' => $this->cycle->id, 'household_id' => $household->id, 'item_id' => $item->id, 'quantity' => $qty, 'household_size_at_activation' => $household->household_size]);
    }

    private function batch(Item $item, float $qty, ?string $expiry = null): StockBatch
    {
        return app(StockService::class)->receive($this->warehouse, $item, ['batch_number' => Str::upper(Str::random(6)), 'quantity' => $qty, 'expiry_date' => $expiry, 'received_at' => now()->subDays(10)->toDateString(), 'supplier' => 'Test'], $this->warehouseOfficer);
    }

    /** A closed session at the point with one handover line of $qty for each household, $weeksAgo weeks back. */
    private function handover(DistributionPoint $point, Item $item, float $qty, int $weeksAgo, array $households, ?Entitlement $entitlement = null): void
    {
        $day = now()->subWeeks($weeksAgo)->addDays(2); // inside the week bucket that ended $weeksAgo weeks ago
        $session = DistributionSession::create(['code' => DistributionSession::nextCode(), 'distribution_point_id' => $point->id, 'assistance_cycle_id' => $this->cycle->id,
            'warehouse_id' => $point->warehouse_id, 'session_date' => $day->toDateString(), 'status' => 'closed', 'opened_by' => $this->field->id, 'opened_at' => $day, 'closed_by' => $this->field->id, 'closed_at' => $day]);
        $batch = StockBatch::where('item_id', $item->id)->first() ?? $this->batch($item, 1000);
        foreach ($households as $h) {
            $issuance = DistributionIssuance::create(['distribution_session_id' => $session->id, 'household_id' => $h->id, 'client_uuid' => (string) Str::uuid(), 'issued_by' => $this->field->id, 'issued_at' => $day]);
            $e = $entitlement ?? Entitlement::firstWhere(['household_id' => $h->id, 'item_id' => $item->id]) ?? $this->entitle($h, $item, $qty);
            DistributionIssuanceLine::create(['distribution_issuance_id' => $issuance->id, 'entitlement_id' => $e->id, 'item_id' => $item->id, 'stock_batch_id' => $batch->id, 'quantity' => $qty]);
        }
    }

    public function test_holt_smoothing_follows_level_and_trend_and_ignores_weeks_before_the_first_handover(): void
    {
        $s = $this->service();

        // Constant series: level stays, no trend, forecast = level × weeks.
        $flat = $s->smooth([0, 0, 100, 100, 100, 100], 2);
        $this->assertEquals(100, $flat['level']);
        $this->assertEquals(0, $flat['trend']);
        $this->assertEquals(200, $flat['forecast']);
        $this->assertSame(4, $flat['weeks']);

        // Rising series: positive trend raises the forecast above the last level.
        $rising = $s->smooth([100, 120, 140, 160], 1, 0.5, 0.3);
        $this->assertGreaterThan(0, $rising['trend']);
        $this->assertGreaterThan(160, $rising['forecast']);
        $this->assertEqualsWithDelta(160, $rising['level'], 1);

        // No history at all.
        $this->assertEquals(['level' => 0.0, 'trend' => 0.0, 'forecast' => 0.0, 'weeks' => 0], $s->smooth([0, 0, 0], 2));
        // A falling series never forecasts below zero.
        $this->assertGreaterThanOrEqual(0, $s->smooth([300, 200, 100, 0, 0], 4)['forecast']);
    }

    public function test_history_is_bucketed_per_week_for_one_point_and_item_only(): void
    {
        $a = $this->household($this->block);
        $b = $this->household($this->block);
        $other = DistributionPoint::create(['code' => 'DP-2', 'name' => 'Riverside', 'block_id' => $this->otherBlock->id, 'warehouse_id' => $this->warehouse->id, 'is_active' => true]);
        $this->handover($this->point, $this->rice, 48, 1, [$a, $b]);   // last week: 96
        $this->handover($this->point, $this->rice, 48, 3, [$a]);       // three weeks ago: 48
        $this->handover($this->point, $this->oil, 4, 1, [$a]);         // other item
        $this->handover($other, $this->rice, 48, 1, [$b]);             // other point
        $this->handover($this->point, $this->rice, 48, 12, [$a, $b]);  // outside the 8-week window

        $history = $this->service()->history($this->point, $this->rice);
        $this->assertCount(8, $history);
        $this->assertEquals([0, 0, 0, 0, 0, 48, 0, 96], array_column($history, 'qty'));
    }

    public function test_planned_quantity_is_what_the_catchment_still_has_to_collect(): void
    {
        $inBlock = $this->household($this->block);
        $servedBefore = $this->household($this->otherBlock);
        $elsewhere = $this->household($this->otherBlock);
        $this->entitle($inBlock, $this->rice, 48);
        $e = $this->entitle($servedBefore, $this->rice, 60);
        $this->entitle($elsewhere, $this->rice, 36);
        $this->handover($this->point, $this->rice, 20, 2, [$servedBefore], $e); // collected 20 of 60 here earlier

        $this->assertEqualsCanonicalizing([$inBlock->id, $servedBefore->id], $this->service()->catchment($this->point)->all());
        $this->assertEquals(88, $this->service()->planned($this->point, $this->rice)); // 48 + (60 − 20)
    }

    public function test_active_alert_in_the_block_adds_an_uplift_and_expired_alerts_do_not(): void
    {
        $alert = HazardAlert::create(['hazard_type' => 'flood', 'severity' => 'warning', 'title' => 'River rising', 'message' => 'Gauge at 2 m', 'status' => 'active', 'issued_by' => $this->coordinator->id, 'issued_at' => now(), 'expires_at' => now()->addDay()]);
        $alert->blocks()->attach($this->block->id);
        $this->assertEquals(20, $this->service()->uplift($this->point)['pct']);

        $alert->update(['expires_at' => now()->subHour()]);
        $this->assertEquals(0, $this->service()->uplift($this->point)['pct']);
    }

    public function test_generate_recommends_the_larger_of_history_and_plan_and_compares_it_with_stock(): void
    {
        $a = $this->household($this->block);
        $b = $this->household($this->block);
        $this->entitle($a, $this->rice, 48);
        $this->entitle($b, $this->rice, 48);
        $this->entitle($a, $this->oil, 4);
        $this->batch($this->rice, 150);
        $this->batch($this->rice, 500, now()->subDay()->toDateString()); // expired: not usable
        foreach ([4, 3, 2, 1] as $weeksAgo) {
            $this->handover($this->point, $this->rice, 48, $weeksAgo, [$a, $b]); // 96 kg every week
        }

        $run = $this->service()->generate(14, $this->coordinator);

        $this->assertSame('FC-00001', $run->code);
        $this->assertSame('holt', $run->method);
        $rice = $run->lines()->where('item_id', $this->rice->id)->first();
        $oil = $run->lines()->where('item_id', $this->oil->id)->first();

        // Rice: 96/week → 192 for 2 weeks; plan: entitlements 96 − 192 collected (capped at 0 per entitlement) → history wins.
        $this->assertEquals(96, $rice->weekly_rate);
        $this->assertEquals(192, $rice->forecast_qty);
        $this->assertEquals(0, $rice->planned_qty);
        $this->assertEquals(192, $rice->recommended_qty);
        $this->assertEquals(150, $rice->stock_available);
        $this->assertEquals(42, $rice->shortfall);
        $this->assertSame('medium', $rice->confidence);
        $this->assertSame(['Handover history', 'Planned entitlements', 'Recommended', 'Stock'], array_column($rice->drivers, 'driver'));

        // Oil: no history, so the plan is the recommendation; nothing in stock.
        $this->assertEquals(0, $oil->forecast_qty);
        $this->assertEquals(4, $oil->planned_qty);
        $this->assertEquals(4, $oil->recommended_qty);
        $this->assertEquals(4, $oil->shortfall);
        $this->assertSame('low', $oil->confidence);
        $this->assertSame(['lines' => 2, 'shortfalls' => 2], ['lines' => $run->summary['lines'], 'shortfalls' => $run->summary['shortfalls']]);
    }

    public function test_hazard_uplift_is_applied_to_the_recommendation(): void
    {
        $a = $this->household($this->block);
        $this->entitle($a, $this->rice, 100);
        $this->batch($this->rice, 1000);
        $alert = HazardAlert::create(['hazard_type' => 'landslide', 'severity' => 'emergency', 'title' => 'Slope failure', 'message' => 'Evacuate', 'status' => 'active', 'issued_by' => $this->coordinator->id, 'issued_at' => now()]);
        $alert->blocks()->attach($this->block->id);

        $line = $this->service()->generate(7)->lines()->first();
        $this->assertEquals(35, $line->uplift_pct);
        $this->assertEquals(135, $line->recommended_qty);
        $this->assertEquals(0, $line->shortfall);
        $this->assertStringContainsString('Emergency alert', collect($line->drivers)->firstWhere('driver', 'Hazard alert')['detail']);
    }

    public function test_smoothing_uses_the_ml_service_when_configured_and_falls_back_locally(): void
    {
        config(['ml.url' => 'http://ml.test']);
        Http::fake(['ml.test/forecast' => Http::sequence()
            ->push(['results' => [['key' => $this->point->id.':'.$this->rice->id, 'level' => 80, 'trend' => 5, 'forecast' => 170, 'model' => 'statsmodels-backtest',
                'note' => 'Holt linear trend and exponential smoothing: the two methods that forecast this point\'s recent weeks best (error 4 against 9 for the fixed rule)']]])
            ->push('down', 503)]);
        $a = $this->household($this->block);
        $this->batch($this->rice, 100);
        $this->handover($this->point, $this->rice, 48, 1, [$a]);

        $first = $this->service()->generate(14, $this->coordinator);
        $this->assertSame('ml-service', $first->method);
        $this->assertEquals(170, $first->lines()->first()->forecast_qty);
        $this->assertEquals(70, $first->lines()->first()->shortfall);
        $explained = collect($first->lines()->first()->drivers)->firstWhere('driver', 'Forecast model');
        $this->assertStringStartsWith('ML service – Holt linear trend and exponential smoothing', $explained['detail']);
        Http::assertSent(fn ($r) => $r->url() === 'http://ml.test/forecast' && $r['horizon_weeks'] == 2 && $r['series'][0]['values'][7] == 48);

        $second = $this->service()->generate(14, $this->coordinator);
        $this->assertSame('holt', $second->method);
        $this->assertNull(collect($second->lines()->first()->drivers)->firstWhere('driver', 'Forecast model'), 'the local rule adds no model line');
        $this->assertEquals(96, $second->lines()->first()->forecast_qty);
    }

    public function test_generating_is_for_warehouse_officers_and_management_with_a_valid_horizon(): void
    {
        $this->actingAs($this->field)->post('/forecasts/generate', ['horizon_days' => 14])->assertForbidden();
        $this->actingAs($this->warehouseOfficer)->from('/forecasts')->post('/forecasts/generate', ['horizon_days' => 10])->assertRedirect('/forecasts')->assertSessionHasErrors('horizon_days');
        $this->assertSame(0, DemandForecastRun::count());

        $this->household($this->block);
        $this->actingAs($this->warehouseOfficer)->post('/forecasts/generate', ['horizon_days' => 30, 'notes' => 'Before the monsoon'])
            ->assertRedirect('/forecasts?run=1')->assertSessionHas('success');
        $run = DemandForecastRun::first();
        $this->assertSame(30, $run->horizon_days);
        $this->assertSame($this->warehouseOfficer->id, $run->generated_by);
        $this->assertSame('Before the monsoon', $run->notes);
    }

    public function test_pages_render_with_and_without_a_forecast(): void
    {
        $this->actingAs($this->field)->get('/forecasts')->assertOk()->assertSee('No forecast has been generated yet');
        $this->actingAs($this->field)->get('/forecasts/points/'.$this->point->id)->assertOk()->assertSee('Market Road');

        $a = $this->household($this->block);
        $this->entitle($a, $this->rice, 48);
        $this->entitle($a, $this->oil, 4);
        $this->batch($this->rice, 1000);
        $run = $this->service()->generate(14, $this->coordinator);

        $this->actingAs($this->field)->get('/forecasts')->assertOk()->assertSee('FC-00001')->assertSee('Rice')->assertSee('Vegetable oil')->assertSee('1 short');
        $this->actingAs($this->field)->get('/forecasts?short=1&run='.$run->id)->assertOk()->assertSee('Vegetable oil')->assertDontSee('Rice <span');
        $this->actingAs($this->field)->get('/forecasts/points/'.$this->point->id)->assertOk()->assertSee('Entitlements still to collect')->assertSee('Shortfall to pre-position');
        $this->actingAs($this->field)->get('/dashboard')->assertOk()->assertSee('Forecast shortfalls');
    }

    public function test_command_generates_a_scheduled_run(): void
    {
        $a = $this->household($this->block);
        $this->entitle($a, $this->rice, 48);

        $this->artisan('forecast:generate', ['--horizon' => 7])->expectsOutputToContain('FC-00001')->assertSuccessful();
        $this->artisan('forecast:generate', ['--horizon' => 9])->assertFailed();
        $this->assertSame(1, DemandForecastRun::count());
        $this->assertSame('Scheduled run', DemandForecastRun::first()->notes);
    }
}
