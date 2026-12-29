<?php

namespace Tests\Feature;

use App\Enums\IntakeStatus;
use App\Models\Block;
use App\Models\ComplaintIntake;
use App\Models\User;
use App\Services\ComplaintTriageService;
use App\Services\GrievanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Feature 10 – Complaint triage.
 */
class ComplaintTriageTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $otherField;

    private User $coordinator;

    private User $warehouse;

    private Block $block;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->otherField = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->warehouse = User::factory()->warehouseOfficer()->create();
        $this->block = Block::factory()->create(['code' => 'B-03', 'name' => 'Riverside']);
    }

    private function triage(): ComplaintTriageService
    {
        return app(ComplaintTriageService::class);
    }

    private function intake(string $text, array $extra = [], ?User $actor = null): ComplaintIntake
    {
        return $this->triage()->receive($extra + ['channel' => 'sms', 'raw_text' => $text], $actor ?? $this->field);
    }

    public function test_english_complaint_is_classified_with_keyword_evidence(): void
    {
        $a = $this->triage()->analyse('The rice bag we received this week was 10 kg short and part of it was rotten.');
        $this->assertSame('en', $a['language']);
        $this->assertSame('assistance', $a['category']);
        $this->assertSame('normal', $a['urgency']);
        $this->assertFalse($a['sensitive']);
        $this->assertSame(100, $a['confidence']);
        $this->assertEqualsCanonicalizing(['rice', 'short', 'rotten', 'kg', 'bag'], $a['keywords']['assistance']);
    }

    public function test_bangla_complaint_is_classified_and_inflected_words_still_match(): void
    {
        $a = $this->triage()->analyse('গত সপ্তাহে চাল পাইনি, আমার নাম তালিকায় নেই।');
        $this->assertSame('bn', $a['language']);
        $this->assertSame('exclusion', $a['category']);   // তালিকায় matches তালিকা, পাইনি matches
        $this->assertSame('high', $a['urgency']);         // exclusion defaults to high
        $this->assertContains('তালিকা', $a['keywords']['exclusion']);

        // "ধন্যবাদ" must not match "বাদ" (excluded): Bangla keywords match at the start of a word only.
        $thanks = $this->triage()->analyse('বয়স্কদের জন্য আলাদা লাইন হলে ভালো হয়, ধন্যবাদ।');
        $this->assertSame('feedback', $thanks['category']);
        $this->assertSame('low', $thanks['urgency']);
        $this->assertArrayNotHasKey('exclusion', $thanks['keywords']);
    }

    public function test_safety_words_make_a_complaint_critical_and_restricted_even_in_romanised_bangla(): void
    {
        $a = $this->triage()->analyse('Rat e alo nai, meyera latrine e jete bhoy pay. Gotokal ekjon ke mardhor kora hoyeche.');
        $this->assertSame('safety', $a['category']);
        $this->assertSame('critical', $a['urgency']);
        $this->assertTrue($a['sensitive']);
        $this->assertContains('mardhor', $a['urgency_hits']);

        $staff = $this->triage()->analyse('Volunteer at the counter asked 200 taka to give the card.');
        $this->assertSame('staff_conduct', $staff['category']);
        $this->assertTrue($staff['sensitive']);

        $none = $this->triage()->analyse('hello test message please ignore');
        $this->assertNull($none['category']);
        $this->assertSame(0, $none['confidence']);
        $this->assertSame('unknown', $this->triage()->detectLanguage('০১৭১১ 123'));
        $this->assertSame('mixed', $this->triage()->detectLanguage('ঘরের ছাদ ফুটো, water leaking'));
    }

    public function test_block_is_detected_from_code_or_name_and_the_intake_keeps_the_analysis(): void
    {
        $intake = $this->intake('পানির কল তিন দিন ধরে নষ্ট, B-03 এ কেউ আসেনি।', ['sender' => '01711000003']);
        $this->assertSame('CI-00001', $intake->code);
        $this->assertSame($this->block->id, $intake->suggested_block_id);
        $this->assertSame('services', $intake->suggested_category);
        $this->assertSame('high', $intake->suggested_urgency); // "তিন দিন" raises it
        $this->assertSame(IntakeStatus::New, $intake->status);
        $this->assertSame('keywords', $intake->analysis['method']);

        $byName = $this->intake('The latrine in riverside is full and smells.');
        $this->assertSame($this->block->id, $byName->suggested_block_id);
        $this->assertNull($this->intake('No block mentioned here, just no water.')->suggested_block_id);
    }

    public function test_repeated_complaints_are_linked_to_the_first_one(): void
    {
        $first = $this->intake('গত সপ্তাহে চাল পাইনি, আমার নাম তালিকায় নেই।', ['sender' => '01711000301', 'received_at' => now()->subDay()]);
        $sameSender = $this->intake('আবার বলছি, আমার নাম তালিকায় নেই, চাল পাইনি।', ['sender' => '01711000301']);
        $sameWords = $this->intake('গত সপ্তাহে চাল পাইনি আমার নাম তালিকায় নেই', ['sender' => '01711000999']);
        $different = $this->intake('Our shelter roof is leaking since the storm.', ['sender' => '01711000301']);

        $this->assertSame($first->id, $sameSender->repeat_of_id);   // same sender, same category
        $this->assertSame($first->id, $sameWords->repeat_of_id);    // near-identical wording
        $this->assertNull($different->repeat_of_id);                // same sender but another topic
        $this->actingAs($this->field)->get("/triage/{$sameSender->id}")->assertOk()->assertSee('Looks like a repeat of')->assertSee($first->code);
    }

    public function test_batch_paste_logs_one_complaint_per_line_with_optional_sender(): void
    {
        $this->actingAs($this->field)->post('/triage', ['mode' => 'batch', 'channel' => 'sms', 'batch' => "01711000001: পানির কল তিন দিন ধরে নষ্ট\n\nvolunteer asked 200 taka for the card\nhi"])
            ->assertRedirect('/triage')->assertSessionHas('success', '2 complaint(s) logged and triaged.');
        $this->assertSame(2, ComplaintIntake::count());
        $this->assertSame('01711000001', ComplaintIntake::first()->sender);
        $this->assertSame('services', ComplaintIntake::first()->suggested_category);
        $this->assertSame('staff_conduct', ComplaintIntake::find(2)->suggested_category);

        $this->actingAs($this->field)->from('/triage/new')->post('/triage', ['mode' => 'batch', 'channel' => 'sms', 'batch' => "  \n hi"])->assertRedirect('/triage/new')->assertSessionHasErrors('batch');
        $this->actingAs($this->field)->from('/triage/new')->post('/triage', ['mode' => 'single', 'channel' => 'sms', 'raw_text' => 'abc'])->assertSessionHasErrors('raw_text');
    }

    public function test_reviewer_confirms_or_corrects_and_accuracy_is_measured(): void
    {
        $agreed = $this->intake('The rice bag was 10 kg short and rotten.');
        $corrected = $this->intake('পানির কল তিন দিন ধরে নষ্ট');

        $this->actingAs($this->field)->post("/triage/{$agreed->id}/review", ['category' => 'assistance', 'urgency' => 'normal'])->assertRedirect("/triage/{$agreed->id}");
        $this->actingAs($this->coordinator)->post("/triage/{$corrected->id}/review", ['category' => 'services', 'urgency' => 'critical', 'note' => 'Whole block without water'])->assertRedirect();

        $this->assertSame(IntakeStatus::Reviewed, $agreed->fresh()->status);
        $this->assertSame('critical', $corrected->fresh()->final_urgency);
        $this->assertSame(['reviewed' => 2, 'category_agreement' => 100, 'urgency_agreement' => 50], $this->triage()->accuracy());
        $this->actingAs($this->field)->get('/triage')->assertOk()->assertSee('100%')->assertSee('urgency 50%');
        $this->actingAs($this->field)->get("/triage/{$corrected->id}")->assertOk()->assertSee('corrected the suggestion');

        $this->actingAs($this->field)->from("/triage/{$agreed->id}")->post("/triage/{$agreed->id}/review", ['category' => 'spa', 'urgency' => 'normal'])->assertSessionHasErrors('category');
    }

    public function test_converting_opens_a_grievance_with_the_confirmed_category_and_links_both_ways(): void
    {
        if (! class_exists(GrievanceService::class)) {
            $this->markTestSkipped('Feature 11 is not installed.');
        }
        $intake = $this->intake('Volunteer at the B-03 counter asked 200 taka to give the card.', ['sender' => '01711000302', 'received_at' => now()->subHours(5)]);

        $response = $this->actingAs($this->coordinator)->post("/triage/{$intake->id}/convert", ['category' => 'staff_conduct', 'urgency' => 'high', 'subject' => 'Volunteer asking money for cards']);
        $intake->refresh();
        $grievance = $intake->grievance();
        $response->assertRedirect("/grievances/{$grievance->id}");

        $this->assertSame(IntakeStatus::Converted, $intake->status);
        $this->assertSame('staff_conduct', $grievance->category->value);
        $this->assertSame('high', $grievance->urgency->value);
        $this->assertSame('Volunteer asking money for cards', $grievance->subject);
        $this->assertSame($intake->raw_text, $grievance->description);
        $this->assertSame('sms', $grievance->channel);
        $this->assertSame('en', $grievance->language);
        $this->assertSame('01711000302', $grievance->complainant_contact);
        $this->assertSame($this->block->id, $grievance->block_id);
        $this->assertEquals($intake->received_at->timestamp, $grievance->received_at->timestamp);
        $this->assertEquals($intake->received_at->copy()->addHours(72)->timestamp, $grievance->due_at->timestamp); // high = 72 h

        // Already triaged: no second grievance.
        $this->actingAs($this->coordinator)->post("/triage/{$intake->id}/convert", ['category' => 'staff_conduct', 'urgency' => 'high'])->assertForbidden();
        $this->actingAs($this->coordinator)->get("/triage/{$intake->id}")->assertOk()->assertSee($grievance->code);
    }

    public function test_dismissal_needs_a_reason_and_sensitive_complaints_are_hidden_from_other_field_staff(): void
    {
        $sensitive = $this->intake('Gotokal ekjon ke mardhor kora hoyeche, bhoy pacchi.', [], $this->field);
        $ordinary = $this->intake('The latrine is full and smells.', [], $this->field);
        $this->assertTrue($sensitive->sensitive);

        $this->actingAs($this->otherField)->get('/triage')->assertOk()->assertSee($ordinary->code)->assertDontSee($sensitive->code);
        $this->actingAs($this->otherField)->get("/triage/{$sensitive->id}")->assertForbidden();
        $this->actingAs($this->field)->get("/triage/{$sensitive->id}")->assertOk();   // logged it
        $this->actingAs($this->coordinator)->get("/triage/{$sensitive->id}")->assertOk()->assertSee('restricted');

        $this->actingAs($this->field)->from("/triage/{$ordinary->id}")->post("/triage/{$ordinary->id}/dismiss", ['reason' => 'ok'])->assertSessionHasErrors('reason');
        $this->actingAs($this->field)->post("/triage/{$ordinary->id}/dismiss", ['reason' => 'Test message from the gateway'])->assertRedirect('/triage');
        $this->assertSame(IntakeStatus::Dismissed, $ordinary->fresh()->status);
    }

    public function test_warehouse_officers_can_log_but_not_triage(): void
    {
        $intake = $this->intake('No water at the tap for three days.', [], $this->warehouse);
        $this->assertSame($this->warehouse->id, $intake->logged_by);
        $this->actingAs($this->warehouse)->post("/triage/{$intake->id}/review", ['category' => 'services', 'urgency' => 'high'])->assertForbidden();
        $this->actingAs($this->warehouse)->post("/triage/{$intake->id}/dismiss", ['reason' => 'Not a complaint'])->assertForbidden();
        $this->actingAs($this->warehouse)->get('/triage')->assertOk()->assertSee($intake->code);
        $this->actingAs($this->field)->get('/dashboard')->assertOk()->assertSee('Complaints to triage');
    }

    public function test_analysis_uses_the_ml_service_when_configured_and_falls_back_to_keywords(): void
    {
        config(['ml.url' => 'http://ml.test']);
        Http::fake(['ml.test/triage' => Http::sequence()
            ->push(['results' => [['key' => 0, 'language' => 'bn', 'category' => 'shelter', 'urgency' => 'high', 'confidence' => 0.91, 'keywords' => ['shelter' => ['model']]]]])
            ->push('down', 503)]);

        $remote = $this->intake('আমাদের ঘরের ছাদ ফুটো হয়ে গেছে');
        $this->assertSame('ml-service', $remote->analysis['method']);
        $this->assertSame('shelter', $remote->suggested_category);
        $this->assertSame('high', $remote->suggested_urgency);
        $this->assertSame(91, $remote->confidence);
        Http::assertSent(fn ($r) => $r->url() === 'http://ml.test/triage' && $r['texts'][0]['text'] === 'আমাদের ঘরের ছাদ ফুটো হয়ে গেছে');

        $local = $this->intake('আমাদের ঘরের ছাদ ফুটো হয়ে গেছে');
        $this->assertSame('keywords', $local->analysis['method']);
        $this->assertSame('shelter', $local->suggested_category);
        $this->assertSame('normal', $local->suggested_urgency);
    }

    public function test_bangla_typed_in_latin_letters_is_labelled_and_filed_as_bangla(): void
    {
        $triage = $this->triage();
        $this->assertSame('bn-latn', $triage->detectLanguage('Rat e B-01 e alo nai, meyera latrine e jete bhoy pay.'));
        $this->assertSame('bn-latn', $triage->detectLanguage('Tripol purono hoye fete jacche.'));
        $this->assertSame('en', $triage->detectLanguage('Need tarpaulin urgently'));
        $this->assertSame('en', $triage->detectLanguage('Rat problem in the kitchen, please send someone.'));
        $this->assertSame('mixed', $triage->detectLanguage('Roof ভেঙে গেছে please'));

        $intake = $this->intake('Amader ghore pani nai, tin din dhore keu ashe na.');
        $this->assertSame(['bn-latn', 'Bangla in Latin letters'], [$intake->language, $intake->languageLabel()]);
        $this->actingAs($this->field)->get("/triage/{$intake->id}")->assertOk()->assertSee('Bangla in Latin letters');
        $this->actingAs($this->coordinator)->get('/triage?language=bn-latn')->assertOk()->assertSee($intake->code);

        $this->actingAs($this->coordinator)->post("/triage/{$intake->id}/convert", ['category' => 'services', 'urgency' => 'high'])->assertRedirect();
        $this->assertSame('bn', $intake->fresh()->grievance()->language);
    }

    public function test_the_ml_service_can_restrict_a_complaint_whatever_category_wins(): void
    {
        config(['ml.url' => 'http://ml.test']);
        Http::fake(['ml.test/triage' => Http::sequence()
            ->push(['results' => [['key' => 0, 'language' => 'en', 'category' => 'services', 'urgency' => 'high', 'confidence' => 0.58, 'sensitive' => true,
                'scores' => ['services' => 58, 'safety' => 34], 'keywords' => ['services' => ['water']]]]])
            ->push(['results' => [['key' => 0, 'language' => 'en', 'category' => null, 'urgency' => 'normal', 'confidence' => 0, 'sensitive' => true, 'scores' => []]]])]);

        $restricted = $this->intake('Boys wait at the water point and say bad things to the girls.');
        $this->assertSame(['services', true, 58], [$restricted->suggested_category, $restricted->sensitive, $restricted->confidence]);
        $this->actingAs($this->field)->get("/triage/{$restricted->id}")->assertOk()
            ->assertSee('ML service')->assertSee('Model probability per category')->assertSee('58%')->assertSee('34%')->assertSee('Yes – management');

        $none = $this->intake('hello');
        $this->assertNull($none->suggested_category);
        $this->assertFalse($none->sensitive, 'without a category nothing is restricted');
        $this->actingAs($this->field)->get("/triage/{$none->id}")->assertOk()->assertSee('Not recognised as a complaint');
    }
}
