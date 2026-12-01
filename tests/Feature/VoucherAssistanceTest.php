<?php

namespace Tests\Feature;

use App\Enums\ClaimStatus;
use App\Enums\VoucherStatus;
use App\Models\AssistanceCycle;
use App\Models\Block;
use App\Models\Household;
use App\Models\Item;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorClaim;
use App\Models\Voucher;
use App\Models\VoucherProgramme;
use App\Models\VoucherRedemption;
use App\Services\EntitlementPlanner;
use App\Services\HouseholdService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature 16 – Cash and voucher assistance.
 */
class VoucherAssistanceTest extends TestCase
{
    use RefreshDatabase;

    private User $coordinator;

    private User $field;

    private User $admin;

    private AssistanceCycle $cycle;

    private Household $family;  // 4 people

    private Household $single;  // 1 person

    private Household $notEntitled;

    private Vendor $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->admin = User::factory()->admin()->create();

        $blockA = Block::factory()->create(['code' => 'B-01']);
        $blockB = Block::factory()->create(['code' => 'B-02']);
        $households = app(HouseholdService::class);
        $this->family = $households->register(['block_id' => $blockA->id, 'head_name' => 'Fatema', 'household_size' => 4, 'consent_given' => true], $this->field);
        $this->single = $households->register(['block_id' => $blockA->id, 'head_name' => 'Noor', 'household_size' => 1, 'consent_given' => true], $this->field);
        $this->notEntitled = $households->register(['block_id' => $blockB->id, 'head_name' => 'Karim', 'household_size' => 3, 'consent_given' => true], $this->field);

        // The cycle only covers block B-01.
        $this->cycle = AssistanceCycle::create(['name' => 'November food', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(10)->toDateString(), 'status' => 'draft', 'created_by' => $this->coordinator->id]);
        $this->cycle->blocks()->sync([$blockA->id]);
        $this->cycle->rules()->create(['item_id' => Item::factory()->create()->id, 'min_household_size' => 1, 'max_household_size' => null, 'base_quantity' => 0, 'per_member_quantity' => 12]);
        app(EntitlementPlanner::class)->activate($this->cycle, $this->coordinator);

        $this->shop = Vendor::create(['code' => 'VND-01', 'name' => 'Rahman Store', 'block_id' => $blockA->id, 'is_active' => true]);
    }

    private function issuedProgramme(array $overrides = []): VoucherProgramme
    {
        $this->actingAs($this->coordinator)->post('/cash/programmes', array_merge([
            'name' => 'Fresh food voucher', 'assistance_cycle_id' => $this->cycle->id,
            'base_value' => 300, 'per_member_value' => 150, 'max_value' => 800,
            'valid_from' => now()->toDateString(), 'valid_until' => now()->addDays(14)->toDateString(),
        ], $overrides))->assertSessionHasNoErrors();
        $programme = VoucherProgramme::latest('id')->firstOrFail();
        $this->actingAs($this->coordinator)->post("/cash/programmes/{$programme->id}/issue")->assertSessionHasNoErrors();

        return $programme->fresh();
    }

    private function voucherOf(Household $household): Voucher
    {
        return Voucher::where('household_id', $household->id)->firstOrFail();
    }

    private function redeem(Voucher $voucher, float $amount, array $extra = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->field)->post('/cash/redeem', array_merge(['vendor_id' => $this->shop->id, 'code' => $voucher->code, 'amount' => $amount], $extra));
    }

    public function test_vouchers_go_only_to_entitled_households_with_the_size_rule_and_cap(): void
    {
        $programme = $this->issuedProgramme();

        $this->assertSame(2, $programme->vouchers()->count());
        $this->assertEquals(800, $this->voucherOf($this->family)->value);   // 300 + 4×150 = 900, capped at 800
        $this->assertEquals(450, $this->voucherOf($this->single)->value);   // 300 + 150
        $this->assertFalse(Voucher::where('household_id', $this->notEntitled->id)->exists());
        $this->assertStringStartsWith('CV-', $this->voucherOf($this->single)->code);

        // A programme can only be issued once.
        $this->actingAs($this->coordinator)->post("/cash/programmes/{$programme->id}/issue")->assertForbidden();
    }

    public function test_programme_needs_an_active_cycle_and_management_rights(): void
    {
        $draft = AssistanceCycle::create(['name' => 'Draft', 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDay()->toDateString(), 'status' => 'draft', 'created_by' => $this->coordinator->id]);
        $this->actingAs($this->coordinator)->post('/cash/programmes', [
            'name' => 'X', 'assistance_cycle_id' => $draft->id, 'base_value' => 100, 'per_member_value' => 0,
            'valid_from' => now()->toDateString(), 'valid_until' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors('assistance_cycle_id');

        $this->actingAs($this->field)->get('/cash/programmes/create')->assertForbidden();
    }

    public function test_partial_redemptions_until_the_balance_is_used(): void
    {
        $this->issuedProgramme();
        $voucher = $this->voucherOf($this->single); // 450

        $this->redeem($voucher, 200)->assertSessionHasNoErrors();
        $this->redeem($voucher, 300)->assertSessionHasErrors('amount'); // only 250 left
        $this->redeem($voucher, 250)->assertSessionHasNoErrors();

        $voucher->refresh();
        $this->assertSame(VoucherStatus::Redeemed, $voucher->status);
        $this->assertEquals(0, $voucher->balance());
        $this->redeem($voucher, 1)->assertSessionHasErrors('code');
    }

    public function test_redemption_rejects_unknown_expired_cancelled_and_inactive_vendor(): void
    {
        $programme = $this->issuedProgramme();
        $voucher = $this->voucherOf($this->family);

        $this->actingAs($this->field)->post('/cash/redeem', ['vendor_id' => $this->shop->id, 'code' => 'CV-NOTAVOUCHER', 'amount' => 10])->assertSessionHasErrors('code');

        $suspended = Vendor::create(['code' => 'VND-02', 'name' => 'Closed shop', 'is_active' => false]);
        $this->actingAs($this->field)->post('/cash/redeem', ['vendor_id' => $suspended->id, 'code' => $voucher->code, 'amount' => 10])->assertSessionHasErrors('vendor_id');

        $this->travelTo(now()->addDays(15));
        $this->redeem($voucher, 10)->assertSessionHasErrors('code');
        $this->travelBack();

        $this->actingAs($this->coordinator)->post("/cash/vouchers/{$voucher->id}/cancel", ['cancel_reason' => 'Reported stolen'])->assertSessionHasNoErrors();
        $this->redeem($voucher, 10)->assertSessionHasErrors('code');
        $this->assertSame(0, VoucherRedemption::count());
        $this->assertNotNull($programme);
    }

    public function test_optional_household_card_check_must_match(): void
    {
        $this->issuedProgramme();
        $voucher = $this->voucherOf($this->family);

        $this->redeem($voucher, 50, ['token_uid' => $this->single->activeToken->token_uid])->assertSessionHasErrors('token_uid');
        $this->redeem($voucher, 50, ['token_uid' => $this->family->activeToken->token_uid])->assertSessionHasNoErrors();

        $this->assertTrue(VoucherRedemption::sole()->token_checked);
    }

    public function test_matching_claim_is_reconciled_and_settled_by_another_person(): void
    {
        $this->issuedProgramme();
        $this->redeem($this->voucherOf($this->family), 500);
        $this->redeem($this->voucherOf($this->single), 450);

        $this->actingAs($this->field)->post('/cash/claims', ['vendor_id' => $this->shop->id, 'period_to' => now()->toDateString(), 'claimed_amount' => 950])->assertSessionHasNoErrors();
        $claim = VendorClaim::sole();
        $this->assertSame(ClaimStatus::Reconciled, $claim->status);
        $this->assertSame(2, $claim->redemption_count);
        $this->assertSame(2, VoucherRedemption::where('vendor_claim_id', $claim->id)->count());

        // The submitter cannot pay their own claim.
        $this->actingAs($this->field)->post("/cash/claims/{$claim->id}/settle", ['payment_reference' => 'TXN1'])->assertForbidden();
        $this->actingAs($this->coordinator)->post("/cash/claims/{$claim->id}/settle", ['payment_reference' => 'bKash 8F3K2L'])->assertSessionHasNoErrors();

        $claim->refresh();
        $this->assertSame(ClaimStatus::Settled, $claim->status);
        $this->assertEquals(950, $claim->settled_amount);

        // Redemptions are never claimed twice.
        $this->actingAs($this->field)->post('/cash/claims', ['vendor_id' => $this->shop->id, 'period_to' => now()->toDateString(), 'claimed_amount' => 950])->assertSessionHasErrors('period_to');
    }

    public function test_mismatching_claim_is_raised_for_review_and_only_the_verified_amount_is_paid(): void
    {
        $this->issuedProgramme();
        $this->redeem($this->voucherOf($this->family), 500);

        $this->actingAs($this->coordinator)->post('/cash/claims', ['vendor_id' => $this->shop->id, 'period_to' => now()->toDateString(), 'claimed_amount' => 650, 'invoice_reference' => 'INV-77'])->assertSessionHasNoErrors();
        $claim = VendorClaim::sole();
        $this->assertSame(ClaimStatus::Discrepancy, $claim->status);
        $this->assertEquals(150, $claim->difference);

        // A discrepancy cannot be paid before review, and not by its submitter.
        $this->actingAs($this->admin)->post("/cash/claims/{$claim->id}/settle", ['payment_reference' => 'X'])->assertForbidden();
        $this->actingAs($this->coordinator)->post("/cash/claims/{$claim->id}/approve", ['review_note' => 'Vendor added unrecorded sales'])->assertForbidden();

        $this->actingAs($this->admin)->post("/cash/claims/{$claim->id}/approve", ['review_note' => 'Vendor included two sales without a voucher scan; pay recorded only.'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/cash/claims/{$claim->id}/settle", ['payment_reference' => 'BANK-1102'])->assertSessionHasNoErrors();
        $this->assertEquals(500, $claim->fresh()->settled_amount);
    }

    public function test_rejected_claim_releases_its_redemptions_for_a_corrected_claim(): void
    {
        $this->issuedProgramme();
        $this->redeem($this->voucherOf($this->single), 450);
        $this->actingAs($this->field)->post('/cash/claims', ['vendor_id' => $this->shop->id, 'period_to' => now()->toDateString(), 'claimed_amount' => 900]);
        $claim = VendorClaim::sole();

        $this->actingAs($this->coordinator)->post("/cash/claims/{$claim->id}/reject", ['review_note' => 'Invoice doubled the amount, resubmit'])->assertSessionHasNoErrors();
        $this->assertSame(ClaimStatus::Rejected, $claim->fresh()->status);
        $this->assertNull(VoucherRedemption::sole()->vendor_claim_id);

        $this->actingAs($this->field)->post('/cash/claims', ['vendor_id' => $this->shop->id, 'period_to' => now()->toDateString(), 'claimed_amount' => 450])->assertSessionHasNoErrors();
        $this->assertSame(ClaimStatus::Reconciled, VendorClaim::latest('id')->first()->status);
    }

    public function test_voucher_pages_render(): void
    {
        $programme = $this->issuedProgramme();
        $voucher = $this->voucherOf($this->family);
        $this->redeem($voucher, 100);

        $this->actingAs($this->coordinator)->get('/cash/programmes')->assertOk()->assertSee($programme->code);
        $this->actingAs($this->coordinator)->get("/cash/programmes/{$programme->id}")->assertOk()->assertSee($this->family->code);
        $this->actingAs($this->coordinator)->get("/cash/programmes/{$programme->id}/print")->assertOk()->assertSee($voucher->code);
        $this->actingAs($this->field)->get('/cash/redeem?vendor_id='.$this->shop->id.'&code='.$voucher->code)->assertOk()->assertSee('Available now');
        $this->actingAs($this->field)->get("/cash/vouchers/{$voucher->id}")->assertOk()->assertSee('Rahman Store');
        $this->actingAs($this->coordinator)->get('/cash/vendors')->assertOk()->assertSee('VND-01');
        $this->actingAs($this->field)->get('/cash/claims/create')->assertOk();
        $this->actingAs($this->coordinator)->get('/dashboard')->assertOk()->assertSee('Vendor claims to settle');
    }
}
