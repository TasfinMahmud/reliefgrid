<?php

namespace Tests\Feature;

use App\Enums\ReferralStatus;
use App\Models\Block;
use App\Models\Grievance;
use App\Models\Household;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\Referral;
use App\Models\User;
use App\Services\GrievanceService;
use App\Services\PartnerDirectoryService;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature 9 – Referral management.
 */
class ReferralTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $otherField;

    private User $coordinator;

    private User $warehouse;

    private Block $block;

    private Partner $partner;

    private PartnerService $clinic;

    private PartnerService $protection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->otherField = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->warehouse = User::factory()->warehouseOfficer()->create();
        $this->block = Block::factory()->create(['code' => 'B-03']);
        $directory = app(PartnerDirectoryService::class);
        $this->partner = $directory->createPartner(['name' => 'Camp Health Partners', 'type' => 'ngo', 'focal_name' => 'Dr. Farhana', 'focal_phone' => '01811100001']);
        $this->clinic = $directory->createService($this->partner, ['name' => 'Primary health post', 'category' => 'health', 'status' => 'active', 'daily_capacity' => 2, 'block_ids' => [$this->block->id]], $this->coordinator);
        $this->protection = $directory->createService($this->partner, ['name' => 'Protection desk', 'category' => 'protection', 'status' => 'active', 'referral_required' => true, 'block_ids' => [$this->block->id]], $this->coordinator);
    }

    private function service(): ReferralService
    {
        return app(ReferralService::class);
    }

    private function refer(array $data = [], ?User $actor = null): Referral
    {
        return $this->service()->create($data + [
            'partner_service_id' => $this->clinic->id, 'person_name' => 'Rahima Khatun', 'urgency' => 'routine', 'reason' => 'Persistent cough for a month, needs screening.', 'consent_given' => true,
        ], $actor ?? $this->field);
    }

    public function test_field_officer_refers_a_household_member_with_consent_and_a_deadline(): void
    {
        $household = Household::factory()->create(['block_id' => $this->block->id, 'code' => 'HH-000012', 'head_name' => 'Rahima Khatun', 'phone' => '01700000012']);

        $this->actingAs($this->field)->post('/referrals', [
            'partner_service_id' => $this->clinic->id, 'household_code' => 'hh-000012', 'person_name' => 'Rahima Khatun', 'person_age' => 34, 'person_sex' => 'female',
            'contact' => '01700000012', 'urgency' => 'urgent', 'reason' => 'Persistent cough for a month, needs screening.', 'consent_given' => 1,
        ])->assertRedirect('/referrals/1')->assertSessionHas('success');

        $referral = Referral::first();
        $this->assertSame('REF-00001', $referral->code);
        $this->assertSame($household->id, $referral->household_id);
        $this->assertSame($this->block->id, $referral->block_id); // taken from the household
        $this->assertSame(ReferralStatus::Pending, $referral->status);
        $this->assertTrue($referral->consent_given);
        $this->assertEquals(3, $referral->referred_at->diffInDays($referral->feedback_due_at)); // urgent = 3 days
        $this->assertSame('referred', $referral->events->last()->type);
    }

    public function test_referral_needs_consent_an_active_service_a_reason_and_a_known_household(): void
    {
        $this->actingAs($this->field)->from('/referrals/create')->post('/referrals', [
            'partner_service_id' => $this->clinic->id, 'person_name' => 'Rahima Khatun', 'urgency' => 'routine', 'reason' => 'Cough.', 'consent_given' => 0,
        ])->assertRedirect('/referrals/create')->assertSessionHasErrors(['consent_given', 'reason']);

        $this->actingAs($this->field)->from('/referrals/create')->post('/referrals', [
            'partner_service_id' => $this->clinic->id, 'household_code' => 'HH-999999', 'person_name' => 'Rahima Khatun', 'urgency' => 'routine', 'reason' => 'Persistent cough for a month.', 'consent_given' => 1,
        ])->assertSessionHasErrors('household_code');

        $this->clinic->update(['status' => 'suspended']);
        $this->actingAs($this->field)->from('/referrals/create')->post('/referrals', [
            'partner_service_id' => $this->clinic->id, 'person_name' => 'Rahima Khatun', 'urgency' => 'routine', 'reason' => 'Persistent cough for a month.', 'consent_given' => 1,
        ])->assertSessionHasErrors('partner_service_id');
        $this->assertSame(0, Referral::count());
    }

    public function test_referral_follows_accept_start_complete(): void
    {
        $referral = $this->refer();
        $this->actingAs($this->field)->post("/referrals/{$referral->id}/decide", ['decision' => 'accepted', 'feedback' => 'Appointment Tuesday 10:00'])->assertRedirect("/referrals/{$referral->id}");
        $this->assertSame(ReferralStatus::Accepted, $referral->fresh()->status);
        $this->assertNotNull($referral->fresh()->answered_at);

        $this->actingAs($this->field)->post("/referrals/{$referral->id}/start", ['note' => 'First consultation attended'])->assertRedirect();
        $this->assertSame(ReferralStatus::InService, $referral->fresh()->status);

        $this->actingAs($this->field)->post("/referrals/{$referral->id}/complete", ['outcome' => 'Treated and discharged'])->assertRedirect();
        $referral->refresh();
        $this->assertSame(ReferralStatus::Completed, $referral->status);
        $this->assertSame('Treated and discharged', $referral->outcome);
        $this->assertSame($this->field->id, $referral->closed_by);
        $this->assertSame(['referred', 'accepted', 'started', 'completed'], $referral->events->sortBy('id')->pluck('type')->values()->all());

        // Nothing more can happen to a completed referral.
        $this->actingAs($this->field)->post("/referrals/{$referral->id}/close", ['reason' => 'Moved away'])->assertForbidden();
    }

    public function test_declined_and_closed_referrals_record_why_and_leave_the_open_list(): void
    {
        $declined = $this->refer();
        $this->actingAs($this->coordinator)->post("/referrals/{$declined->id}/decide", ['decision' => 'declined', 'feedback' => 'Cohort full until January'])->assertRedirect();
        $this->assertSame(ReferralStatus::Declined, $declined->fresh()->status);
        $this->assertSame('Cohort full until January', $declined->fresh()->partner_feedback);
        $this->assertNotNull($declined->fresh()->closed_at);

        $closed = $this->refer(['person_name' => 'Noor Alam']);
        $this->actingAs($this->field)->from("/referrals/{$closed->id}")->post("/referrals/{$closed->id}/close", ['reason' => 'ok'])->assertSessionHasErrors('reason');
        $this->actingAs($this->field)->post("/referrals/{$closed->id}/close", ['reason' => 'Family moved to Camp 7'])->assertRedirect();
        $this->assertSame(ReferralStatus::Closed, $closed->fresh()->status);
        $this->assertSame(0, Referral::open()->count());

        // A declined referral cannot be answered again.
        $this->actingAs($this->coordinator)->post("/referrals/{$declined->id}/decide", ['decision' => 'accepted'])->assertForbidden();
    }

    public function test_overdue_referrals_are_those_past_their_feedback_deadline_without_a_reply(): void
    {
        $late = $this->refer(['referred_at' => now()->subDays(9)]);            // routine: due after 7 days
        $inTime = $this->refer(['referred_at' => now()->subDays(2)]);
        $answeredLate = $this->refer(['referred_at' => now()->subDays(20)]);
        $this->service()->decide($answeredLate, true, null, $this->field);
        $this->service()->start($answeredLate, null, $this->field);

        $this->assertSame([$late->id], Referral::overdue()->pluck('id')->all());
        $this->assertTrue($late->fresh()->isOverdue());
        $this->assertFalse($inTime->fresh()->isOverdue());

        $this->actingAs($this->field)->get('/referrals?overdue=1')->assertOk()->assertSee($late->code)->assertDontSee($inTime->code);
        $this->actingAs($this->field)->get("/referrals/{$late->id}")->assertOk()->assertSee('reply was due')->assertSee('Dr. Farhana');
        $this->actingAs($this->field)->get('/dashboard')->assertOk()->assertSee('Referrals awaiting reply')->assertSee('1 overdue');
    }

    public function test_daily_capacity_is_a_warning_not_a_block(): void
    {
        $this->refer();
        $this->refer(['person_name' => 'Second person']);
        $this->assertSame(['today' => 2, 'capacity' => 2, 'full' => true], $this->service()->capacity($this->clinic));

        $this->actingAs($this->field)->get('/referrals/create')->assertOk()->assertSee('today 2/2');
        $third = $this->refer(['person_name' => 'Third person']);
        $this->assertSame(3, Referral::count());
        $this->actingAs($this->field)->get("/referrals/{$third->id}")->assertOk()->assertSee('reached its daily capacity');
    }

    public function test_protection_referrals_are_confidential(): void
    {
        $confidential = $this->refer(['partner_service_id' => $this->protection->id, 'person_name' => 'Woman reported by volunteer', 'urgency' => 'emergency']);
        $ordinary = $this->refer(['person_name' => 'Noor Alam']);

        $this->actingAs($this->otherField)->get('/referrals')->assertOk()->assertSee($ordinary->code)->assertDontSee($confidential->code);
        $this->actingAs($this->otherField)->get("/referrals/{$confidential->id}")->assertForbidden();
        $this->actingAs($this->otherField)->post("/referrals/{$confidential->id}/decide", ['decision' => 'accepted'])->assertForbidden();
        $this->actingAs($this->field)->get("/referrals/{$confidential->id}")->assertOk()->assertSee('confidential');
        $this->actingAs($this->coordinator)->get('/referrals')->assertOk()->assertSee($confidential->code);
        $this->assertEquals(1, $confidential->referred_at->diffInDays($confidential->feedback_due_at)); // emergency = 1 day
    }

    public function test_warehouse_officers_cannot_refer_but_can_read_the_list(): void
    {
        $this->actingAs($this->warehouse)->get('/referrals/create')->assertForbidden();
        $this->actingAs($this->warehouse)->post('/referrals', ['partner_service_id' => $this->clinic->id, 'person_name' => 'X Y', 'urgency' => 'routine', 'reason' => 'Persistent cough for a month.', 'consent_given' => 1])->assertForbidden();
        $this->actingAs($this->warehouse)->get('/referrals')->assertOk();
    }

    public function test_referral_from_a_grievance_is_linked_and_prefilled(): void
    {
        if (! class_exists(Grievance::class)) {
            $this->markTestSkipped('Feature 11 is not installed.');
        }
        $grievance = app(GrievanceService::class)->receive([
            'channel' => 'help_desk', 'language' => 'bn', 'category' => 'services', 'urgency' => 'normal', 'subject' => 'No doctor at the clinic',
            'description' => 'The clinic has had no doctor for a week and my child is sick.', 'block_id' => $this->block->id, 'complainant_name' => 'Rahima Khatun', 'complainant_contact' => '01700000012',
        ], $this->field);

        $this->actingAs($this->field)->get("/grievances/{$grievance->id}")->assertOk()->assertSee('Refer to partner');
        $this->actingAs($this->field)->get("/referrals/create?grievance={$grievance->id}")->assertOk()->assertSee($grievance->code)->assertSee('Rahima Khatun');

        $this->actingAs($this->field)->post('/referrals', [
            'partner_service_id' => $this->clinic->id, 'grievance_id' => $grievance->id, 'block_id' => $this->block->id, 'person_name' => 'Rahima Khatun', 'contact' => '01700000012',
            'urgency' => 'urgent', 'reason' => $grievance->description, 'consent_given' => 1,
        ])->assertRedirect('/referrals/1');
        $referral = Referral::first();
        $this->assertSame($grievance->id, $referral->grievance_id);
        $this->assertSame($grievance->id, $referral->grievance()?->id);
        $this->actingAs($this->field)->get('/referrals/1')->assertOk()->assertSee('From grievance')->assertSee($grievance->code);
    }

    public function test_service_page_lists_its_referrals(): void
    {
        $referral = $this->refer();
        $this->actingAs($this->coordinator)->get("/partners/services/{$this->clinic->id}")->assertOk()->assertSee($referral->code)->assertSee('Refer someone here');
    }
}
