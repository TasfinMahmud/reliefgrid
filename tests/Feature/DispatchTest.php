<?php

namespace Tests\Feature;

use App\Enums\DiscrepancyStatus;
use App\Enums\DispatchStatus;
use App\Enums\MovementType;
use App\Models\Block;
use App\Models\Dispatch;
use App\Models\DispatchDiscrepancy;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\DispatchService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature 7 – Last-mile dispatch and delivery confirmation.
 */
class DispatchTest extends TestCase
{
    use RefreshDatabase;

    private User $warehouseOfficer;

    private User $field;

    private User $coordinator;

    private Warehouse $warehouse;

    private Block $block;

    private StockBatch $rice;

    private StockBatch $tarps;

    private Vehicle $truck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warehouseOfficer = User::factory()->warehouseOfficer()->create();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->warehouse = Warehouse::factory()->create(['code' => 'WH-MAIN']);
        $this->block = Block::factory()->create(['code' => 'B-03']);

        $stock = app(StockService::class);
        $this->rice = $stock->receive($this->warehouse, Item::factory()->create(['name' => 'Rice', 'unit' => 'kg']),
            ['batch_number' => 'RICE-1', 'quantity' => 2000, 'expiry_date' => now()->addMonths(6)->toDateString(), 'received_at' => now()->toDateString()], $this->warehouseOfficer);
        $this->tarps = $stock->receive($this->warehouse, Item::factory()->create(['name' => 'Tarpaulin', 'unit' => 'pcs']),
            ['batch_number' => 'TARP-1', 'quantity' => 100, 'received_at' => now()->toDateString()], $this->warehouseOfficer);

        $this->truck = Vehicle::create(['registration_number' => 'COX-TA-11-2345', 'type' => 'truck', 'capacity_kg' => 1000, 'driver_name' => 'Karim', 'is_active' => true]);
    }

    private function plan(array $overrides = []): Dispatch
    {
        $this->actingAs($this->warehouseOfficer)->post('/dispatches', array_merge([
            'warehouse_id' => $this->warehouse->id,
            'destination_block_id' => $this->block->id,
            'destination_point' => 'DP-2 Riverside',
            'planned_for' => now()->toDateString(),
            'vehicle_id' => $this->truck->id,
        ], $overrides))->assertSessionHasNoErrors();

        return Dispatch::latest('id')->firstOrFail();
    }

    private function addLine(Dispatch $dispatch, StockBatch $batch, float $qty)
    {
        return $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$dispatch->id}/lines", ['stock_batch_id' => $batch->id, 'quantity' => $qty]);
    }

    private function loadedAndDeparted(): Dispatch
    {
        $dispatch = $this->plan();
        $this->addLine($dispatch, $this->rice, 800)->assertSessionHasNoErrors();
        $this->addLine($dispatch, $this->tarps, 40)->assertSessionHasNoErrors();
        $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$dispatch->id}/depart", ['note' => 'Seal 4471'])->assertSessionHasNoErrors();

        return $dispatch->fresh();
    }

    public function test_planning_a_dispatch_records_the_first_tracking_event(): void
    {
        $dispatch = $this->plan();

        $this->assertSame('DSP-00001', $dispatch->code);
        $this->assertSame(DispatchStatus::Planned, $dispatch->status);
        $this->assertSame($this->truck->id, $dispatch->vehicle_id);
        $this->assertGreaterThanOrEqual(2, $dispatch->events()->count()); // planned + vehicle assigned

        $this->actingAs($this->warehouseOfficer)->post('/dispatches', [
            'warehouse_id' => $this->warehouse->id, 'destination_block_id' => $this->block->id,
            'destination_point' => 'DP-2', 'planned_for' => now()->subDay()->toDateString(),
        ])->assertSessionHasErrors('planned_for');
    }

    public function test_field_officer_cannot_plan_or_load_a_dispatch(): void
    {
        $this->actingAs($this->field)->get('/dispatches/create')->assertForbidden();
        $dispatch = $this->plan();
        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/lines", ['stock_batch_id' => $this->rice->id, 'quantity' => 10])->assertForbidden();
    }

    public function test_lines_cannot_exceed_free_stock_including_other_planned_dispatches(): void
    {
        $first = $this->plan();
        $this->addLine($first, $this->rice, 1500)->assertSessionHasNoErrors();

        $second = $this->plan();
        $this->addLine($second, $this->rice, 600)->assertSessionHasErrors('quantity'); // only 500 free
        $this->addLine($second, $this->rice, 500)->assertSessionHasNoErrors();

        // Adding the same batch again merges into one line and is still checked.
        $this->addLine($first, $this->rice, 1)->assertSessionHasErrors('quantity');
        $this->assertCount(1, $first->lines);
    }

    public function test_departure_needs_lines_a_free_vehicle_and_capacity(): void
    {
        $dispatch = $this->plan();
        $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$dispatch->id}/depart")->assertSessionHasErrors('lines');

        $this->addLine($dispatch, $this->rice, 1200); // 1200 kg on a 1000 kg truck
        $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$dispatch->id}/depart")->assertSessionHasErrors('vehicle_id');
        $this->assertSame(DispatchStatus::Planned, $dispatch->fresh()->status);
        $this->assertSame(0, StockMovement::where('type', MovementType::Issue->value)->count());

        // Same truck already on the road with another dispatch.
        $busy = $this->loadedAndDeparted();
        $this->assertSame(DispatchStatus::Dispatched, $busy->status);
        $small = $this->plan();
        $this->addLine($small, $this->tarps, 5);
        $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$small->id}/depart")->assertSessionHasErrors('vehicle_id');
    }

    public function test_departure_issues_every_line_from_the_stock_ledger(): void
    {
        $dispatch = $this->loadedAndDeparted();

        $this->assertSame(DispatchStatus::Dispatched, $dispatch->status);
        $issues = StockMovement::where('reference_type', Dispatch::class)->where('reference_id', $dispatch->id)->get();
        $this->assertCount(2, $issues);
        $this->assertEquals(1200, app(StockService::class)->batchBalance($this->rice));
        $this->assertEquals(60, app(StockService::class)->batchBalance($this->tarps));
        $this->assertTrue($dispatch->lines->every(fn ($line) => $line->stock_movement_id !== null));

        // The manifest is locked once on the road.
        $this->addLine($dispatch, $this->rice, 10)->assertForbidden();
    }

    public function test_en_route_tracking_records_timestamped_events(): void
    {
        $dispatch = $this->loadedAndDeparted();

        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/track", ['status' => 'in_transit', 'location' => 'Kutupalong checkpoint', 'note' => 'Road flooded, 30 min delay'])->assertSessionHasNoErrors();
        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/track", ['status' => 'arrived', 'location' => 'DP-2'])->assertSessionHasNoErrors();

        $dispatch->refresh();
        $this->assertSame(DispatchStatus::Arrived, $dispatch->status);
        $this->assertNotNull($dispatch->arrived_at);
        $this->assertTrue($dispatch->events()->where('location', 'Kutupalong checkpoint')->exists());

        // Arrived dispatches cannot go back on the road.
        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/track", ['status' => 'in_transit'])->assertForbidden();
    }

    public function test_matching_receipt_delivers_without_discrepancies(): void
    {
        $dispatch = $this->loadedAndDeparted();
        $received = $dispatch->lines->mapWithKeys(fn ($l) => [$l->id => (float) $l->quantity])->all();

        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/receive", ['received_by_name' => 'Salma (DP-2 lead)', 'received' => $received])
            ->assertSessionHasNoErrors();

        $dispatch->refresh();
        $this->assertSame(DispatchStatus::Delivered, $dispatch->status);
        $this->assertSame('Salma (DP-2 lead)', $dispatch->received_by_name);
        $this->assertSame(0, DispatchDiscrepancy::count());
    }

    public function test_quantity_differences_create_discrepancies_automatically(): void
    {
        $dispatch = $this->loadedAndDeparted();
        $riceLine = $dispatch->lines->firstWhere('stock_batch_id', $this->rice->id);
        $tarpLine = $dispatch->lines->firstWhere('stock_batch_id', $this->tarps->id);

        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/receive", [
            'received_by_name' => 'Salma',
            'received' => [$riceLine->id => 775, $tarpLine->id => 40],
            'condition' => [$riceLine->id => '1 bag torn, 25 kg lost'],
        ])->assertSessionHasNoErrors();

        $discrepancy = DispatchDiscrepancy::sole();
        $this->assertSame('shortage', $discrepancy->type);
        $this->assertEquals(-25, $discrepancy->difference);
        $this->assertSame(DiscrepancyStatus::Open, $discrepancy->status);

        // Only management can resolve it, and a note is required.
        $this->actingAs($this->field)->post("/dispatches/discrepancies/{$discrepancy->id}/resolve", ['resolution_note' => 'Written off as transit loss'])->assertForbidden();
        $this->actingAs($this->coordinator)->post("/dispatches/discrepancies/{$discrepancy->id}/resolve", ['resolution_note' => 'short'])->assertSessionHasErrors('resolution_note');
        $this->actingAs($this->coordinator)->post("/dispatches/discrepancies/{$discrepancy->id}/resolve", ['resolution_note' => 'Written off as transit loss, driver briefed'])->assertSessionHasNoErrors();
        $this->assertSame(DiscrepancyStatus::Resolved, $discrepancy->fresh()->status);
    }

    public function test_receipt_needs_every_line_and_a_different_person_than_the_dispatcher(): void
    {
        $dispatch = $this->loadedAndDeparted();
        $first = $dispatch->lines->first();

        $this->actingAs($this->field)->post("/dispatches/{$dispatch->id}/receive", ['received_by_name' => 'Salma', 'received' => [$first->id => 800]])
            ->assertSessionHasErrors();
        $this->assertSame(DispatchStatus::Dispatched, $dispatch->fresh()->status);

        $all = $dispatch->lines->mapWithKeys(fn ($l) => [$l->id => (float) $l->quantity])->all();
        $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$dispatch->id}/receive", ['received_by_name' => 'Me', 'received' => $all])->assertForbidden();
    }

    public function test_planned_dispatch_can_be_cancelled_without_touching_stock(): void
    {
        $dispatch = $this->plan();
        $this->addLine($dispatch, $this->rice, 100);
        $this->actingAs($this->warehouseOfficer)->post("/dispatches/{$dispatch->id}/cancel", ['cancel_reason' => 'Distribution postponed by the camp authority'])->assertSessionHasNoErrors();

        $this->assertSame(DispatchStatus::Cancelled, $dispatch->fresh()->status);
        $this->assertEquals(2000, app(StockService::class)->batchBalance($this->rice));
        // Cancelled lines no longer reserve stock.
        $this->assertEquals(2000, app(DispatchService::class)->freeQuantity($this->rice));
    }

    public function test_dispatch_pages_render(): void
    {
        $dispatch = $this->loadedAndDeparted();

        $this->actingAs($this->field)->get('/dispatches')->assertOk()->assertSee($dispatch->code);
        $this->actingAs($this->field)->get("/dispatches/{$dispatch->id}")->assertOk()->assertSee('COX-TA-11-2345')->assertSee('Seal 4471');
        $this->actingAs($this->field)->get("/dispatches/{$dispatch->id}/manifest")->assertOk()->assertSee('Delivery manifest');
        $this->actingAs($this->field)->get('/dispatches/discrepancies')->assertOk();
        $this->actingAs($this->warehouseOfficer)->get('/vehicles')->assertOk()->assertSee('COX-TA-11-2345');
        $this->actingAs($this->warehouseOfficer)->get('/dashboard')->assertOk()->assertSee('Active dispatches');
    }
}
