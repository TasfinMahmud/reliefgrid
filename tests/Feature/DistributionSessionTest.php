<?php

namespace Tests\Feature;

use App\Enums\DistributionExceptionType;
use App\Enums\MovementType;
use App\Models\AssistanceCycle;
use App\Models\Block;
use App\Models\DistributionException;
use App\Models\DistributionIssuance;
use App\Models\DistributionIssuanceLine;
use App\Models\DistributionPoint;
use App\Models\DistributionSession;
use App\Models\Household;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\EntitlementPlanner;
use App\Services\HouseholdService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Feature 3 – Distribution session and queue management.
 */
class DistributionSessionTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private Item $rice;

    private Item $oil;

    private Warehouse $warehouse;

    private DistributionPoint $point;

    private AssistanceCycle $cycle;

    private Household $family;   // 3 people: 36 kg rice, 2 litres oil

    private Household $single;   // 1 person: 12 kg rice, 2 litres oil

    private string $familyToken;

    private string $singleToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $warehouseOfficer = User::factory()->warehouseOfficer()->create();

        $block = Block::factory()->create(['code' => 'B-01']);
        $this->rice = Item::factory()->create(['name' => 'Rice', 'unit' => 'kg']);
        $this->oil = Item::factory()->create(['name' => 'Oil', 'unit' => 'litre']);

        $households = app(HouseholdService::class);
        $this->family = $households->register(['block_id' => $block->id, 'head_name' => 'Fatema Begum', 'household_size' => 3, 'consent_given' => true], $this->field);
        $this->single = $households->register(['block_id' => $block->id, 'head_name' => 'Noor Alam', 'household_size' => 1, 'consent_given' => true], $this->field);
        $this->familyToken = $this->family->activeToken->token_uid;
        $this->singleToken = $this->single->activeToken->token_uid;

        $this->cycle = AssistanceCycle::create(['name' => 'November food', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(10)->toDateString(), 'status' => 'draft', 'created_by' => $this->coordinator->id]);
        $this->cycle->rules()->createMany([
            ['item_id' => $this->rice->id, 'min_household_size' => 1, 'max_household_size' => null, 'base_quantity' => 0, 'per_member_quantity' => 12],
            ['item_id' => $this->oil->id, 'min_household_size' => 1, 'max_household_size' => null, 'base_quantity' => 2, 'per_member_quantity' => 0],
        ]);
        app(EntitlementPlanner::class)->activate($this->cycle, $this->coordinator);

        $this->warehouse = Warehouse::factory()->create(['code' => 'WH-MAIN']);
        $stock = app(StockService::class);
        // Two rice batches: the one expiring first must be used first (FEFO).
        $stock->receive($this->warehouse, $this->rice, ['batch_number' => 'RICE-LATE', 'quantity' => 500, 'expiry_date' => now()->addMonths(6)->toDateString(), 'received_at' => now()->toDateString()], $warehouseOfficer);
        $stock->receive($this->warehouse, $this->rice, ['batch_number' => 'RICE-SOON', 'quantity' => 20, 'expiry_date' => now()->addDays(10)->toDateString(), 'received_at' => now()->toDateString()], $warehouseOfficer);
        $stock->receive($this->warehouse, $this->oil, ['batch_number' => 'OIL-1', 'quantity' => 3, 'expiry_date' => null, 'received_at' => now()->toDateString()], $warehouseOfficer);

        $this->point = DistributionPoint::create(['code' => 'DP-1', 'name' => 'Market Road', 'block_id' => $block->id, 'warehouse_id' => $this->warehouse->id, 'is_active' => true]);
    }

    private function openSession(): DistributionSession
    {
        $this->actingAs($this->field)->post('/distribution/sessions', [
            'distribution_point_id' => $this->point->id,
            'assistance_cycle_id' => $this->cycle->id,
            'warehouse_id' => $this->warehouse->id,
            'session_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        return DistributionSession::latest('id')->firstOrFail();
    }

    private function issuedQuantity(Household $household, Item $item): float
    {
        return (float) DistributionIssuanceLine::where('item_id', $item->id)
            ->whereIn('distribution_issuance_id', DistributionIssuance::where('household_id', $household->id)->select('id'))
            ->sum('quantity');
    }

    public function test_field_officer_opens_a_session_for_an_active_cycle_only(): void
    {
        $session = $this->openSession();
        $this->assertSame('DS-00001', $session->code);
        $this->assertTrue($session->isOpen());

        // A second open session for the same point and cycle is refused.
        $this->actingAs($this->field)->post('/distribution/sessions', [
            'distribution_point_id' => $this->point->id, 'assistance_cycle_id' => $this->cycle->id,
            'warehouse_id' => $this->warehouse->id, 'session_date' => now()->toDateString(),
        ])->assertSessionHasErrors('distribution_point_id');

        // A draft cycle cannot be distributed.
        $draft = AssistanceCycle::create(['name' => 'Draft', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDay()->toDateString(), 'status' => 'draft', 'created_by' => $this->coordinator->id]);
        $this->actingAs($this->field)->post('/distribution/sessions', [
            'distribution_point_id' => $this->point->id, 'assistance_cycle_id' => $draft->id,
            'warehouse_id' => $this->warehouse->id, 'session_date' => now()->toDateString(),
        ])->assertSessionHasErrors('assistance_cycle_id');

        // Past dates are rejected.
        $this->actingAs($this->field)->post('/distribution/sessions', [
            'distribution_point_id' => $this->point->id, 'assistance_cycle_id' => $this->cycle->id,
            'warehouse_id' => $this->warehouse->id, 'session_date' => now()->subDay()->toDateString(),
        ])->assertSessionHasErrors('session_date');
    }

    public function test_shelter_assessor_cannot_open_or_operate_a_session(): void
    {
        $assessor = User::factory()->shelterAssessor()->create();
        $session = $this->openSession();

        $this->actingAs($assessor)->get('/distribution/sessions/create')->assertForbidden();
        $this->actingAs($assessor)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken])->assertForbidden();
    }

    public function test_verify_shows_remaining_entitlement_and_stock(): void
    {
        $session = $this->openSession();

        $response = $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/verify", ['token_uid' => strtolower($this->familyToken)])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('household.code', $this->family->code);

        $rice = collect($response->json('lines'))->firstWhere('item_id', $this->rice->id);
        $this->assertEquals(36, $rice['entitled']);
        $this->assertEquals(36, $rice['remaining']);
        $this->assertEquals(520, $rice['available']);
    }

    public function test_verify_rejects_unknown_lost_and_inactive_cards(): void
    {
        $session = $this->openSession();

        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/verify", ['token_uid' => 'RG-DOESNOTEXIST'])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('type', DistributionExceptionType::UnknownToken->value);

        $old = $this->familyToken;
        app(HouseholdService::class)->reissueToken($this->family, 'Card lost', $this->field);
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/verify", ['token_uid' => $old])
            ->assertOk()->assertJsonPath('ok', false)->assertJsonPath('type', DistributionExceptionType::InactiveToken->value);

        app(HouseholdService::class)->deactivate($this->single, 'Relocated', $this->coordinator);
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/verify", ['token_uid' => $this->singleToken])
            ->assertOk()->assertJsonPath('ok', false);
    }

    public function test_issuing_writes_ledger_entries_first_expiry_first_out(): void
    {
        $session = $this->openSession();

        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken])
            ->assertOk()->assertJsonPath('status', 'issued');

        $this->assertEquals(36, $this->issuedQuantity($this->family, $this->rice));
        $this->assertEquals(2, $this->issuedQuantity($this->family, $this->oil));

        // 20 kg came from the batch expiring soon, the remaining 16 kg from the later batch.
        $lines = DistributionIssuanceLine::where('item_id', $this->rice->id)->with('batch')->get();
        $this->assertEquals(20, $lines->firstWhere('batch.batch_number', 'RICE-SOON')->quantity);
        $this->assertEquals(16, $lines->firstWhere('batch.batch_number', 'RICE-LATE')->quantity);

        $issues = StockMovement::where('type', MovementType::Issue->value)->where('reference_type', DistributionIssuance::class)->get();
        $this->assertCount(3, $issues);
        $this->assertEquals(-38, $issues->sum('quantity'));
        $this->assertTrue(app(StockService::class)->reconcile($this->warehouse)->every(fn ($row) => $row['ok']));
    }

    public function test_a_household_can_never_collect_more_than_its_entitlement(): void
    {
        $session = $this->openSession();

        // Partial collection first: 10 kg of rice only.
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken, 'items' => [$this->rice->id => 10]])
            ->assertOk()->assertJsonPath('status', 'issued');

        // Asking for 30 kg more is limited to the 26 kg that remain, and recorded as an exception.
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken, 'items' => [$this->rice->id => 30]])
            ->assertOk()->assertJsonPath('status', 'partial');
        $this->assertEquals(36, $this->issuedQuantity($this->family, $this->rice));
        $this->assertTrue(DistributionException::where('type', DistributionExceptionType::OverEntitlement->value)->exists());

        // Collect the oil, then any further attempt is a duplicate collection.
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken])->assertOk();
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken])
            ->assertStatus(422)->assertJsonPath('status', 'rejected')->assertJsonPath('exceptions.0', DistributionExceptionType::AlreadyCollected->value);
        $this->assertEquals(2, $this->issuedQuantity($this->family, $this->oil));
    }

    public function test_replaying_the_same_write_never_issues_twice(): void
    {
        $session = $this->openSession();
        $uuid = (string) Str::uuid();
        $payload = ['token_uid' => $this->singleToken, 'client_uuid' => $uuid];

        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", $payload)->assertOk()->assertJsonPath('status', 'issued');
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", $payload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/sync", ['operations' => [$payload + ['kind' => 'issue']]])
            ->assertOk()->assertJsonPath('results.0.status', 'duplicate');

        $this->assertSame(1, DistributionIssuance::count());
        $this->assertEquals(12, $this->issuedQuantity($this->single, $this->rice));
    }

    public function test_offline_queue_from_two_devices_is_replayed_without_double_issuing(): void
    {
        $session = $this->openSession();
        $issuedAt = now()->subMinutes(5)->toIso8601String();

        // Device A and device B both served the same household while offline.
        $deviceA = ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $this->singleToken, 'issued_at' => $issuedAt];
        $deviceB = ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $this->singleToken, 'issued_at' => $issuedAt];
        $other = ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $this->familyToken, 'items' => [$this->rice->id => 36], 'issued_at' => $issuedAt];
        $exception = ['kind' => 'exception', 'client_uuid' => (string) Str::uuid(), 'type' => 'damaged_card', 'details' => 'Card torn, could not be scanned'];

        $results = $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/sync", ['operations' => [$deviceA, $other, $exception]])
            ->assertOk()->json('results');
        $this->assertSame(['issued', 'issued', 'recorded'], array_column($results, 'status'));

        $results = $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/sync", ['operations' => [$deviceB, $deviceA, $exception]])
            ->assertOk()->json('results');
        $this->assertSame('rejected', $results[0]['status']);   // second device: duplicate collection flagged
        $this->assertSame('duplicate', $results[1]['status']);  // same write uploaded again
        $this->assertSame('recorded', $results[2]['status']);

        $this->assertEquals(12, $this->issuedQuantity($this->single, $this->rice));
        $this->assertSame(2, DistributionIssuance::count());
        $this->assertTrue(DistributionIssuance::where('household_id', $this->single->id)->first()->offline);
        $this->assertSame(1, DistributionException::where('type', DistributionExceptionType::AlreadyCollected->value)->count());
        $this->assertSame(1, DistributionException::where('type', DistributionExceptionType::DamagedCard->value)->count());
    }

    public function test_stock_shortage_issues_what_is_available_and_records_an_exception(): void
    {
        $session = $this->openSession();
        // Oil stock is 3 litres: the family gets 2, the single person only the last 1.
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken])->assertOk();
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->singleToken])
            ->assertOk()->assertJsonPath('status', 'partial');

        $this->assertEquals(1, $this->issuedQuantity($this->single, $this->oil));
        $this->assertTrue(DistributionException::where('type', DistributionExceptionType::StockShortage->value)->where('household_id', $this->single->id)->exists());
    }

    public function test_closed_session_rejects_new_handovers_but_accepts_writes_made_before_closing(): void
    {
        $session = $this->openSession();
        $madeWhileOpen = now()->subMinute()->toIso8601String();
        $this->travel(2)->minutes();
        $this->actingAs($this->field)->post("/distribution/sessions/{$session->id}/close", ['closing_notes' => 'Done'])->assertRedirect();

        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken])->assertForbidden();
        $this->travel(1)->minutes();

        $results = $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/sync", ['operations' => [
            ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $this->familyToken, 'issued_at' => $madeWhileOpen],
            ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $this->singleToken, 'issued_at' => now()->toIso8601String()],
        ]])->assertOk()->json('results');

        $this->assertSame('issued', $results[0]['status']);
        $this->assertSame('rejected', $results[1]['status']);
        $this->assertTrue(DistributionException::where('type', DistributionExceptionType::SessionClosed->value)->exists());
    }

    public function test_manifest_lists_active_tokens_with_remaining_quantities(): void
    {
        $session = $this->openSession();
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken, 'items' => [$this->rice->id => 6]]);

        $manifest = $this->actingAs($this->field)->getJson("/distribution/sessions/{$session->id}/manifest")->assertOk()->json();

        $this->assertArrayHasKey($this->familyToken, $manifest['households']);
        $rice = collect($manifest['households'][$this->familyToken]['lines'])->firstWhere('item_id', $this->rice->id);
        $this->assertEquals(30, $rice['remaining']);
        $this->assertEquals(514, $manifest['stock'][$this->rice->id]);
    }

    public function test_session_pages_render(): void
    {
        $session = $this->openSession();
        $this->actingAs($this->field)->postJson("/distribution/sessions/{$session->id}/issue", ['token_uid' => $this->familyToken]);
        $this->actingAs($this->field)->post("/distribution/sessions/{$session->id}/exceptions", ['type' => 'identity_mismatch', 'details' => 'Photo ID did not match the card holder'])
            ->assertRedirect();

        $this->actingAs($this->field)->get('/distribution/sessions')->assertOk()->assertSee($session->code);
        $this->actingAs($this->field)->get("/distribution/sessions/{$session->id}")->assertOk()->assertSee($this->family->code)->assertSee('Identity does not match');
        $this->actingAs($this->field)->get("/distribution/sessions/{$session->id}/counter")->assertOk()->assertSee('distribution-counter.js');
        $this->actingAs($this->field)->get('/distribution/points')->assertOk()->assertSee('DP-1');
        $this->actingAs($this->coordinator)->get('/dashboard')->assertOk()->assertSee('Distribution sessions');
    }
}
