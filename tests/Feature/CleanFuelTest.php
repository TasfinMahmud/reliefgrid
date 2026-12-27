<?php

namespace Tests\Feature;

use App\Enums\FuelEnrolmentStatus;
use App\Models\Block;
use App\Models\FuelDistribution;
use App\Models\FuelEnrolment;
use App\Models\Household;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FuelService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature 17 – Clean fuel (LPG) distribution tracking.
 */
class CleanFuelTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $warehouseOfficer;

    private User $coordinator;

    private User $assessor;

    private Block $block;

    private Warehouse $warehouse;

    private Item $lpg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->warehouseOfficer = User::factory()->warehouseOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->assessor = User::factory()->shelterAssessor()->create();
        $this->block = Block::factory()->create(['code' => 'B-02']);
        $this->warehouse = Warehouse::factory()->create(['code' => 'WH-MAIN', 'block_id' => $this->block->id]);
        $this->lpg = Item::factory()->create(['code' => 'LPG', 'name' => 'LPG cylinder 12kg', 'unit' => 'pcs']);
    }

    private function fuel(): FuelService
    {
        return app(FuelService::class);
    }

    private function household(int $size = 4, array $attributes = []): Household
    {
        return Household::factory()->create($attributes + ['block_id' => $this->block->id, 'household_size' => $size]);
    }

    private function stock(int $qty = 10): void
    {
        app(StockService::class)->receive($this->warehouse, $this->lpg, ['batch_number' => 'LPG-'.$qty, 'quantity' => $qty, 'expiry_date' => null, 'received_at' => now()->toDateString()], $this->warehouseOfficer);
    }

    public function test_refill_interval_follows_the_household_size(): void
    {
        $this->assertSame(45, $this->fuel()->intervalFor(1));
        $this->assertSame(45, $this->fuel()->intervalFor(3));
        $this->assertSame(30, $this->fuel()->intervalFor(4));
        $this->assertSame(30, $this->fuel()->intervalFor(6));
        $this->assertSame(21, $this->fuel()->intervalFor(7));
        $this->assertSame(21, $this->fuel()->intervalFor(15));
    }

    public function test_enrolment_hands_over_the_starter_kit_through_the_stock_ledger(): void
    {
        $this->stock(5);
        $household = $this->household(5, ['code' => 'HH-000007']);

        $this->actingAs($this->field)->post('/fuel', ['household_code' => 'hh-000007', 'warehouse_id' => $this->warehouse->id, 'cylinder_serial' => 'CYL-1001', 'stove_serial' => 'STV-1'])
            ->assertRedirect('/fuel/1')->assertSessionHas('success');

        $enrolment = FuelEnrolment::first();
        $this->assertSame('FE-00001', $enrolment->code);
        $this->assertSame(30, $enrolment->refill_interval_days);
        $this->assertSame($this->block->id, $enrolment->block_id);
        $this->assertSame('CYL-1001', $enrolment->current_cylinder_serial);
        $this->assertSame(FuelEnrolmentStatus::Active, $enrolment->status);
        $this->assertEquals($enrolment->enrolled_at->copy()->addDays(30)->toDateString(), $enrolment->nextRefillDue()->toDateString());

        $kit = $enrolment->distributions()->first();
        $this->assertSame('starter_kit', $kit->type);
        $this->assertNotNull($kit->stock_movement_id);
        $this->assertSame(4.0, app(StockService::class)->warehouseStock($this->warehouse)->first()['balance']);
        $this->assertSame($enrolment->id, StockMovement::find($kit->stock_movement_id)->reference_id);
    }

    public function test_enrolment_rejects_unknown_inactive_or_already_enrolled_households_and_empty_stock(): void
    {
        $household = $this->household();
        $this->actingAs($this->field)->from('/fuel/enrol')->post('/fuel', ['household_code' => 'HH-999999'])->assertRedirect('/fuel/enrol')->assertSessionHasErrors('household_code');

        $inactive = Household::factory()->inactive()->create(['block_id' => $this->block->id]);
        $this->actingAs($this->field)->from('/fuel/enrol')->post('/fuel', ['household_code' => $inactive->code])->assertSessionHasErrors('household_code');

        $this->actingAs($this->field)->post('/fuel', ['household_code' => $household->code])->assertRedirect('/fuel/1');
        $this->actingAs($this->field)->from('/fuel/enrol')->post('/fuel', ['household_code' => $household->code])->assertSessionHasErrors('household_code');

        $other = $this->household();
        $this->actingAs($this->field)->from('/fuel/enrol')->post('/fuel', ['household_code' => $other->code, 'warehouse_id' => $this->warehouse->id])->assertSessionHasErrors('warehouse_id'); // no LPG in stock
        $this->assertSame(1, FuelEnrolment::count());
    }

    public function test_refill_on_time_is_recorded_and_an_early_refill_needs_a_reason(): void
    {
        $enrolment = $this->fuel()->enrol($this->household(4), ['enrolled_at' => now()->subDays(32)], $this->field);

        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/refill", ['cylinder_serial_out' => 'CYL-2'])->assertRedirect("/fuel/{$enrolment->id}")->assertSessionHas('success');
        $enrolment->refresh();
        $this->assertSame(1, $enrolment->refill_count);
        $this->assertSame(0, $enrolment->early_refill_count);
        $this->assertSame('CYL-2', $enrolment->current_cylinder_serial);
        $refill = $enrolment->distributions()->where('type', 'refill')->first();
        $this->assertSame(32, $refill->days_since_last);
        $this->assertFalse($refill->early);

        // Four days later: far too early (interval 30 → early below 24 days).
        $this->actingAs($this->field)->from("/fuel/{$enrolment->id}")->post("/fuel/{$enrolment->id}/refill", ['distributed_at' => now()->addDays(4)->format('Y-m-d H:i:s')])
            ->assertSessionHasErrors('distributed_at'); // future date refused
        $this->travel(4)->days();
        $this->actingAs($this->field)->from("/fuel/{$enrolment->id}")->post("/fuel/{$enrolment->id}/refill", [])->assertRedirect("/fuel/{$enrolment->id}")->assertSessionHasErrors('reason');
        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/refill", ['reason' => 'Cylinder leaked and was replaced by the vendor'])->assertRedirect();
        $enrolment->refresh();
        $this->assertSame(2, $enrolment->refill_count);
        $this->assertSame(1, $enrolment->early_refill_count);
        $this->assertTrue($enrolment->distributions()->where('type', 'refill')->first()->early);
    }

    public function test_overdue_due_soon_and_review_lists(): void
    {
        $overdue = $this->fuel()->enrol($this->household(4, ['head_name' => 'Overdue Family']), ['enrolled_at' => now()->subDays(50)], $this->field); // 30 d interval → overdue after 45
        $due = $this->fuel()->enrol($this->household(4, ['head_name' => 'Due Family']), ['enrolled_at' => now()->subDays(27)], $this->field);          // due in 3 days
        $fine = $this->fuel()->enrol($this->household(4, ['head_name' => 'Fine Family']), ['enrolled_at' => now()->subDays(5)], $this->field);
        $suspended = $this->fuel()->enrol($this->household(4, ['head_name' => 'Suspended Family']), ['enrolled_at' => now()->subDays(60)], $this->field);
        $this->fuel()->safetyCheck($suspended, 'issues', 'Hose cracked', $this->field);

        $this->assertSame([$overdue->id], $this->fuel()->overdue()->pluck('id')->all());   // suspended ones are not chased for refills
        $this->assertSame([$due->id], $this->fuel()->dueSoon()->pluck('id')->all());
        $this->assertTrue($overdue->fresh()->isOverdue());
        $this->assertFalse($fine->fresh()->isDueSoon());

        $early = $this->fuel()->enrol($this->household(1, ['head_name' => 'Early Family']), ['enrolled_at' => now()->subDays(40)], $this->field); // 45 d interval
        foreach ([10, 20, 30] as $offset) {
            $this->fuel()->refill($early->fresh(), ['distributed_at' => now()->subDays(40 - $offset), 'reason' => 'ran out'], $this->field);
        }
        $this->assertSame(3, $early->fresh()->early_refill_count);
        $this->assertSame([$early->id], $this->fuel()->forReview()->pluck('id')->all());

        $this->actingAs($this->field)->get('/fuel/monitoring')->assertOk()->assertSee('Overdue Family')->assertSee('Due Family')->assertSee('Early Family')->assertDontSee('Fine Family');
        $this->actingAs($this->field)->get('/dashboard')->assertOk()->assertSee('LPG households')->assertSee('1 overdue refill(s)');
    }

    public function test_safety_check_with_issues_suspends_refills_until_reactivated_by_management(): void
    {
        $enrolment = $this->fuel()->enrol($this->household(), [], $this->field);
        $this->actingAs($this->field)->from("/fuel/{$enrolment->id}")->post("/fuel/{$enrolment->id}/safety", ['result' => 'issues'])->assertSessionHasErrors('notes');
        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/safety", ['result' => 'issues', 'notes' => 'Regulator leaking'])->assertRedirect();
        $this->assertSame(FuelEnrolmentStatus::Suspended, $enrolment->fresh()->status);

        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/refill", [])->assertForbidden();        // no handover while suspended
        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/reactivate", [])->assertForbidden();    // management only
        $this->actingAs($this->coordinator)->post("/fuel/{$enrolment->id}/reactivate", ['note' => 'Regulator replaced'])->assertRedirect();
        $enrolment->refresh();
        $this->assertSame(FuelEnrolmentStatus::Active, $enrolment->status);
        $this->assertSame('ok', $enrolment->safety_check_result);
        $this->assertFalse($enrolment->safetyCheckDue());
    }

    public function test_cylinder_return_exchange_and_exit(): void
    {
        $this->stock(3);
        $enrolment = $this->fuel()->enrol($this->household(), ['cylinder_serial' => 'CYL-A', 'warehouse_id' => $this->warehouse->id, 'enrolled_at' => now()->subDays(10)], $this->field);

        $this->actingAs($this->warehouseOfficer)->post("/fuel/{$enrolment->id}/exchange", ['type' => 'exchange', 'cylinder_serial_out' => 'CYL-B', 'warehouse_id' => $this->warehouse->id, 'note' => 'valve leaking'])->assertRedirect();
        $enrolment->refresh();
        $this->assertSame('CYL-B', $enrolment->current_cylinder_serial);
        $this->assertNull($enrolment->last_refill_at);                                      // an exchange starts no new interval
        $exchange = $enrolment->distributions()->where('type', 'exchange')->first();
        $this->assertSame('CYL-A', $exchange->cylinder_serial_in);
        $this->assertNotNull($exchange->stock_movement_id);
        $this->assertSame(1.0, app(StockService::class)->warehouseStock($this->warehouse)->first()['balance']); // kit + exchange

        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/exchange", ['type' => 'return'])->assertRedirect();
        $this->assertNull($enrolment->fresh()->current_cylinder_serial);
        $this->assertSame(3, FuelDistribution::count());

        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/exit", ['reason' => 'Family relocated'])->assertForbidden();
        $this->actingAs($this->coordinator)->from("/fuel/{$enrolment->id}")->post("/fuel/{$enrolment->id}/exit", ['reason' => 'ok'])->assertSessionHasErrors('reason');
        $this->actingAs($this->coordinator)->post("/fuel/{$enrolment->id}/exit", ['reason' => 'Family relocated to Camp 7'])->assertRedirect();
        $this->assertSame(FuelEnrolmentStatus::Exited, $enrolment->fresh()->status);
        $this->actingAs($this->field)->post("/fuel/{$enrolment->id}/refill", [])->assertForbidden();
    }

    public function test_coverage_by_block_counts_active_enrolments_against_active_households(): void
    {
        $other = Block::factory()->create(['code' => 'B-05']);
        $this->household();
        $this->household();
        $a = $this->household();
        $b = Household::factory()->create(['block_id' => $other->id, 'household_size' => 2]);
        $this->fuel()->enrol($a, ['enrolled_at' => now()->subDays(70)], $this->field);          // overdue (30 d)
        $this->fuel()->exit($this->fuel()->enrol($b, [], $this->field), 'Relocated', $this->coordinator);

        $coverage = $this->fuel()->coverage()->keyBy(fn ($row) => $row['block']->code);
        $this->assertSame(['households' => 3, 'enrolled' => 1, 'active' => 1, 'overdue' => 1, 'coverage' => 33], array_intersect_key($coverage['B-02'], array_flip(['households', 'enrolled', 'active', 'overdue', 'coverage'])));
        $this->assertSame(0, $coverage['B-05']['active']);
        $this->assertSame(1, $coverage['B-05']['enrolled']);

        $this->actingAs($this->field)->get('/fuel')->assertOk()->assertSee('Coverage by block')->assertSee('33%');
        $this->actingAs($this->field)->get('/fuel?status=exited')->assertOk()->assertSee($b->code)->assertDontSee($a->code);
    }

    public function test_permissions_for_enrolling_and_handovers(): void
    {
        $enrolment = $this->fuel()->enrol($this->household(4), ['enrolled_at' => now()->subDays(31)], $this->field);
        $this->actingAs($this->warehouseOfficer)->get('/fuel/enrol')->assertForbidden();
        $this->actingAs($this->assessor)->post("/fuel/{$enrolment->id}/refill", [])->assertForbidden();
        $this->actingAs($this->warehouseOfficer)->post("/fuel/{$enrolment->id}/refill", ['cylinder_serial_out' => 'CYL-9'])->assertRedirect();
        $this->actingAs($this->assessor)->get("/fuel/{$enrolment->id}")->assertOk()->assertSee('CYL-9');
    }
}
