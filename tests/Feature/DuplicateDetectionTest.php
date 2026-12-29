<?php

namespace Tests\Feature;

use App\Enums\HouseholdStatus;
use App\Enums\ReviewFlagStatus;
use App\Models\Block;
use App\Models\Household;
use App\Models\ReviewFlag;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use App\Services\HouseholdService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Feature 4 – Duplicate and anomaly detection.
 */
class DuplicateDetectionTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private Block $block;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->block = Block::factory()->create(['code' => 'B-01']);
    }

    private function service(): DuplicateDetectionService
    {
        return app(DuplicateDetectionService::class);
    }

    private function household(array $attributes = []): Household
    {
        return Household::factory()->create(array_merge([
            'block_id' => $this->block->id, 'head_name' => 'Fatema Begum', 'phone' => '01710009137', 'head_age' => 30, 'household_size' => 6, 'shelter_number' => 'B-01-S02',
        ], $attributes));
    }

    public function test_pair_score_is_the_sum_of_explained_signals(): void
    {
        $s = $this->service();
        $a = $s->profileFromInput(['id' => 1, 'head_name' => 'Fatema Begum', 'phone' => '+880 1710-009137', 'block_id' => 1, 'shelter_number' => 'B-01-S02', 'head_age' => 30, 'household_size' => 6]);
        $b = $s->profileFromInput(['id' => 2, 'head_name' => 'Fatema Begam', 'phone' => '01710009137', 'block_id' => 1, 'shelter_number' => 'b01 s02', 'head_age' => 32, 'household_size' => 6]);

        $result = $s->comparePair($a, $b);

        // phone 40 + identical name after alias (begam→begum) 35 + shelter 20 + block 5 + age 5 + size 5 = 110 → capped at 100
        $this->assertEquals(100, $result['score']);
        $this->assertSame(['Same phone number', 'Same head of household name', 'Same shelter number', 'Same block', 'Head of household age matches', 'Same household size'],
            array_column($result['signals'], 'signal'));
        $this->assertEquals(110, array_sum(array_column($result['signals'], 'points')));
    }

    public function test_similar_names_earn_partial_points_and_different_families_are_not_flagged(): void
    {
        $s = $this->service();
        $this->assertEqualsWithDelta(0.98, $s->jaroWinkler('mohammed hassan', 'mohammed hasan'), 0.02);
        $this->assertSame(1.0, $s->nameSimilarity($s->profileFromInput(['head_name' => 'Karim Abdul']), $s->profileFromInput(['head_name' => 'Abdul Karim'])));

        $similar = $s->comparePair(
            $s->profileFromInput(['id' => 1, 'head_name' => 'Mohammad Hasan', 'block_id' => 1, 'shelter_number' => 'S-03', 'head_age' => 36, 'household_size' => 3]),
            $s->profileFromInput(['id' => 2, 'head_name' => 'Mohammed Hassan', 'block_id' => 1, 'shelter_number' => 'S-03', 'head_age' => 38, 'household_size' => 3]),
        );
        $this->assertGreaterThanOrEqual(55, $similar['score']);
        $this->assertLessThan(80, $similar['score']);
        $this->assertStringContainsString('Similar head of household name', $similar['signals'][0]['signal']);

        $different = $s->comparePair(
            $s->profileFromInput(['id' => 1, 'head_name' => 'Noor Alam', 'phone' => '01700000001', 'block_id' => 1, 'head_age' => 40, 'household_size' => 4]),
            $s->profileFromInput(['id' => 2, 'head_name' => 'Sakina Bibi', 'phone' => '01700000002', 'block_id' => 1, 'head_age' => 61, 'household_size' => 2]),
        );
        $this->assertEquals(5, $different['score']); // same block only
    }

    public function test_scan_flags_duplicates_and_anomalies_once_and_updates_them_on_rescan(): void
    {
        $original = $this->household();
        $copy = $this->household(['head_name' => 'Fatema Begam', 'head_age' => 31]);
        $this->household(['head_name' => 'Noor Alam', 'phone' => '01700000009', 'shelter_number' => 'B-01-S09', 'household_size' => 16, 'head_age' => 14]);

        $stats = $this->service()->scan();
        $this->assertSame(1, $stats['duplicates']);
        $this->assertSame(2, $stats['anomalies']);
        $this->assertSame(3, $stats['new']);

        $flag = ReviewFlag::duplicates()->first();
        $this->assertSame($original->id, $flag->household_id);
        $this->assertSame($copy->id, $flag->related_household_id);
        $this->assertSame('dup:'.$original->id.':'.$copy->id, $flag->fingerprint);
        $this->assertEqualsCanonicalizing(['size', 'age'], ReviewFlag::anomalies()->pluck('rule')->all());

        // A second scan refreshes the same flags instead of duplicating them.
        $again = $this->service()->scan();
        $this->assertSame(0, $again['new']);
        $this->assertSame(3, ReviewFlag::count());
    }

    public function test_rescan_clears_a_flag_whose_data_was_corrected_and_raises_it_again_if_it_returns(): void
    {
        $this->household();
        $copy = $this->household(['head_name' => 'Fatema Begam']);
        $this->service()->scan();
        $flag = ReviewFlag::duplicates()->firstOrFail();

        $copy->update(['head_name' => 'Rahima Khatun', 'phone' => '01799999999', 'shelter_number' => 'B-01-S40', 'head_age' => 55, 'household_size' => 2]);
        $stats = $this->service()->scan();
        $this->assertSame(1, $stats['cleared']);
        $this->assertSame(ReviewFlagStatus::Cleared, $flag->fresh()->status);

        $copy->update(['phone' => '01710009137', 'head_name' => 'Fatema Begum']);
        $this->service()->scan();
        $this->assertSame(ReviewFlagStatus::Pending, $flag->fresh()->status);
        $this->assertSame(1, ReviewFlag::count());
    }

    public function test_shared_phone_is_an_anomaly_but_not_a_duplicate_by_itself(): void
    {
        $this->household(['head_name' => 'Noor Alam', 'head_age' => 40, 'household_size' => 4, 'shelter_number' => 'S-01']);
        $this->household(['head_name' => 'Rafiq Mia', 'head_age' => 61, 'household_size' => 2, 'shelter_number' => 'S-02']);
        $this->household(['head_name' => 'Jamila Khatun', 'head_age' => 25, 'household_size' => 7, 'shelter_number' => 'S-03']);

        $stats = $this->service()->scan();
        $this->assertSame(0, $stats['duplicates']);
        $this->assertSame(3, $stats['anomalies']);
        $this->assertSame('shared_phone', ReviewFlag::first()->rule);
    }

    public function test_confirming_a_duplicate_deactivates_the_household_not_kept_and_revokes_its_token(): void
    {
        $service = app(HouseholdService::class);
        $keep = $service->register(['block_id' => $this->block->id, 'head_name' => 'Fatema Begum', 'phone' => '01710009137', 'head_age' => 30, 'household_size' => 6, 'shelter_number' => 'S-02', 'consent_given' => true], $this->field);
        $remove = $service->register(['block_id' => $this->block->id, 'head_name' => 'Fatema Begam', 'phone' => '01710009137', 'head_age' => 31, 'household_size' => 6, 'shelter_number' => 'S-02', 'consent_given' => true], $this->field);
        $this->service()->scan();
        $flag = ReviewFlag::duplicates()->firstOrFail();

        $this->actingAs($this->coordinator)->post("/review/{$flag->id}/confirm", ['keep' => $keep->id, 'note' => 'Re-registered after losing the card'])
            ->assertRedirect("/review/{$flag->id}")->assertSessionHas('success');

        $this->assertSame(ReviewFlagStatus::Confirmed, $flag->fresh()->status);
        $this->assertSame(HouseholdStatus::Inactive, $remove->fresh()->status);
        $this->assertStringContainsString("Duplicate of {$keep->code}", $remove->fresh()->deactivation_reason);
        $this->assertNull($remove->fresh()->activeToken);
        $this->assertSame(HouseholdStatus::Active, $keep->fresh()->status);
        $this->assertNotNull($keep->fresh()->activeToken);
    }

    public function test_confirm_requires_one_of_the_two_households_and_an_open_flag(): void
    {
        $this->household();
        $this->household(['head_name' => 'Fatema Begam']);
        $other = $this->household(['head_name' => 'Zakir Hossain', 'phone' => '01700000003', 'shelter_number' => 'S-50', 'head_age' => 70, 'household_size' => 1]);
        $this->service()->scan();
        $flag = ReviewFlag::duplicates()->firstOrFail();

        $this->actingAs($this->coordinator)->from("/review/{$flag->id}")->post("/review/{$flag->id}/confirm", ['keep' => $other->id])
            ->assertRedirect("/review/{$flag->id}")->assertSessionHasErrors('keep');

        $this->actingAs($this->coordinator)->post("/review/{$flag->id}/dismiss", ['note' => 'Two families share the phone'])->assertRedirect('/review');
        $this->assertSame(ReviewFlagStatus::Dismissed, $flag->fresh()->status);

        $this->actingAs($this->coordinator)->from("/review/{$flag->id}")->post("/review/{$flag->id}/confirm", ['keep' => $flag->household_id])
            ->assertForbidden(); // already reviewed
    }

    public function test_dismissal_needs_a_note_and_field_officers_cannot_review(): void
    {
        $this->household();
        $this->household(['head_name' => 'Fatema Begam']);
        $this->service()->scan();
        $flag = ReviewFlag::duplicates()->firstOrFail();

        $this->actingAs($this->coordinator)->from("/review/{$flag->id}")->post("/review/{$flag->id}/dismiss", ['note' => 'ok'])
            ->assertRedirect("/review/{$flag->id}")->assertSessionHasErrors('note');
        $this->actingAs($this->field)->get('/review')->assertForbidden();
        $this->actingAs($this->field)->post("/review/{$flag->id}/dismiss", ['note' => 'Different families'])->assertForbidden();
        $this->actingAs($this->field)->post('/review/scan')->assertForbidden();
        $this->assertSame(ReviewFlagStatus::Pending, $flag->fresh()->status);
    }

    public function test_pre_registration_check_lists_look_alikes_for_the_desk(): void
    {
        $existing = $this->household();
        $this->household(['head_name' => 'Zakir Hossain', 'phone' => '01700000003', 'shelter_number' => 'S-50', 'head_age' => 70, 'household_size' => 1]);

        $this->actingAs($this->field)->get('/review/check?head_name=Fatema+Begam&phone=01710009137&block_id='.$this->block->id)
            ->assertOk()->assertSee($existing->code)->assertSee('look like this family')->assertDontSee('Zakir Hossain');

        $this->actingAs($this->field)->get('/review/check?head_name=Someone+Else&phone=01600000000')
            ->assertOk()->assertSee('No active household looks like this one');
    }

    public function test_household_page_shows_the_duplicate_panel(): void
    {
        $a = $this->household();
        $b = $this->household(['head_name' => 'Fatema Begam']);
        $this->service()->scan();

        $this->actingAs($this->coordinator)->get("/households/{$a->id}")->assertOk()->assertSee('Duplicate check')->assertSee('Looks like')->assertSee($b->code);
        $this->actingAs($this->coordinator)->get('/review')->assertOk()->assertSee($a->code)->assertSee($b->code)->assertSee('very likely');
        $this->actingAs($this->coordinator)->get('/review/'.ReviewFlag::first()->id)->assertOk()->assertSee('Side by side')->assertSee('Same phone number');
    }

    public function test_pair_scoring_uses_the_ml_service_when_configured_and_falls_back_locally(): void
    {
        config(['ml.url' => 'http://ml.test', 'ml.timeout' => 2]);
        Http::fake(['ml.test/duplicates' => Http::sequence()
            ->push(['results' => [['score' => 91.5, 'signals' => [['signal' => 'Model match', 'detail' => 'p=0.91', 'points' => 91.5]]]]])
            ->push('service down', 503)]);
        $a = $this->household();
        $b = $this->household(['head_name' => 'Fatema Begam']);

        $this->service()->scan();
        $flag = ReviewFlag::duplicates()->firstOrFail();
        $this->assertEquals(91.5, $flag->score);
        $this->assertSame('Model match', $flag->signals[0]['signal']);
        $this->assertSame(['ml-service', 'ML service'], [$flag->rule, $flag->scoredBy()]);
        $this->actingAs($this->coordinator)->get('/review/'.$flag->id)->assertOk()->assertSee('scored by the ML service');
        Http::assertSent(fn ($request) => $request->url() === 'http://ml.test/duplicates' && count($request['pairs']) === 1 && $request['pairs'][0]['a']['code'] === $a->code
            && $request['pairs'][0]['a']['block_code'] === $a->block->code && $request['pairs'][0]['a']['shelter_label'] === $a->shelter_number);

        $this->service()->scan(); // second call: the service answers 503
        $this->assertEquals(100, $flag->fresh()->score); // local rules took over
        $this->assertSame([null, 'point rules'], [$flag->fresh()->rule, $flag->fresh()->scoredBy()]);
        $this->actingAs($this->coordinator)->get('/review/'.$flag->id)->assertOk()->assertSee('scored by the point rules');
        $this->assertSame($b->id, $flag->fresh()->related_household_id);
    }

    public function test_scan_command_reports_its_work(): void
    {
        $this->household();
        $this->household(['head_name' => 'Fatema Begam']);

        $this->artisan('households:scan-duplicates')->expectsOutputToContain('1 possible duplicate(s)')->assertSuccessful();
        $this->assertSame(1, ReviewFlag::count());
    }
}
