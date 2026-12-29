<?php

namespace Tests\Feature;

use App\Enums\DamageGrade;
use App\Models\Block;
use App\Models\DamageAssessment;
use App\Models\Household;
use App\Models\ShelterRepairRequest;
use App\Models\User;
use App\Services\DamageGradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Feature 13 – Damage severity grading from photos.
 */
class DamageGradingTest extends TestCase
{
    use RefreshDatabase;

    private User $assessor;

    private User $field;

    private User $warehouse;

    private User $coordinator;

    private Block $block;

    private Household $household;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->assessor = User::factory()->shelterAssessor()->create();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->warehouse = User::factory()->warehouseOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->block = Block::factory()->create(['code' => 'B-06']);
        $this->household = Household::factory()->create(['block_id' => $this->block->id, 'code' => 'HH-000021', 'shelter_number' => 'B-06-S07']);
    }

    private function grading(): DamageGradingService
    {
        return app(DamageGradingService::class);
    }

    /** @return array<string,mixed> */
    private function checklist(array $overrides = []): array
    {
        return $overrides + ['roof_damage_pct' => 80, 'wall_damage_pct' => 50, 'floor' => 'intact', 'structure' => 'leaning', 'water' => 'wet', 'exposure' => 'none', 'cause' => 'storm'];
    }

    private function photo(string $name = 'roof.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 640, 480);
    }

    public function test_score_is_the_sum_of_the_checklist_drivers_and_gives_the_grade(): void
    {
        $r = $this->grading()->grade(['roof_damage_pct' => 80, 'wall_damage_pct' => 50, 'floor' => 'intact', 'structure' => 'leaning', 'water' => 'wet', 'exposure' => 'none']);
        // roof 80% × 30 = 24, walls 50% × 30 = 15, floor 0, leaning 10, wet 5, exposure 0 → 54 → major
        $this->assertEquals(54.0, $r['score']);
        $this->assertSame(DamageGrade::Major, $r['grade']);
        $this->assertSame(['Roof damaged', 'Walls damaged', 'Floor', 'Structure', 'Water', 'Hazard exposure'], array_column($r['drivers'], 'factor'));
        $this->assertEquals($r['score'], array_sum(array_column($r['drivers'], 'points')));

        $this->assertSame(DamageGrade::Destroyed, $this->grading()->grade(['roof_damage_pct' => 100, 'wall_damage_pct' => 100, 'floor' => 'washed_out', 'structure' => 'collapsing', 'water' => 'flooded', 'exposure' => 'both'])['grade']);
        $this->assertEquals(100.0, $this->grading()->grade(['roof_damage_pct' => 100, 'wall_damage_pct' => 100, 'floor' => 'washed_out', 'structure' => 'collapsing', 'water' => 'flooded', 'exposure' => 'both'])['score']); // capped
        $this->assertSame(DamageGrade::Minor, $this->grading()->grade(['roof_damage_pct' => 20, 'wall_damage_pct' => 10])['grade']);
        $this->assertSame(DamageGrade::Moderate, $this->grading()->grade(['roof_damage_pct' => 40, 'wall_damage_pct' => 30, 'water' => 'wet'])['grade']); // 12 + 9 + 5 = 26
        $this->assertSame(DamageGrade::Major, DamageGrade::fromScore(50));
        $this->assertSame(DamageGrade::Moderate, DamageGrade::fromScore(49.9));
    }

    public function test_assessor_records_an_assessment_with_photos_and_gets_the_grade(): void
    {
        $response = $this->actingAs($this->assessor)->post('/damage', $this->checklist([
            'household_code' => 'hh-000021', 'damaged_on' => now()->subDay()->toDateString(), 'occupied' => 1, 'notes' => 'Roof sheets torn off',
            'photos' => [$this->photo('roof.jpg'), $this->photo('wall.jpg')],
        ]));
        $assessment = DamageAssessment::first();
        $response->assertRedirect("/damage/{$assessment->id}")->assertSessionHas('success');

        $this->assertSame('DA-00001', $assessment->code);
        $this->assertSame($this->household->id, $assessment->household_id);
        $this->assertSame($this->block->id, $assessment->block_id);      // from the household
        $this->assertSame('B-06-S07', $assessment->shelter_number);
        $this->assertSame(DamageGrade::Major, $assessment->grade);
        $this->assertEquals(54.0, $assessment->score);
        $this->assertSame('draft', $assessment->status);
        $this->assertSame('checklist', $assessment->method);
        $this->assertCount(2, $assessment->photos);
        Storage::disk('local')->assertExists($assessment->photos->first()->path);
        $this->assertSame('none', $assessment->photos->first()->geo_source);
        $this->assertNotNull($assessment->photos->first()->features['brightness'] ?? null);
        $this->assertStringContainsString('Partial rebuild', $assessment->recommendation()['action']);
    }

    public function test_assessment_needs_a_photo_a_block_and_a_known_household(): void
    {
        $this->actingAs($this->assessor)->from('/damage/new')->post('/damage', $this->checklist(['block_id' => $this->block->id]))
            ->assertRedirect('/damage/new')->assertSessionHasErrors('photos');
        $this->actingAs($this->assessor)->from('/damage/new')->post('/damage', $this->checklist(['household_code' => 'HH-999999', 'photos' => [$this->photo()]]))
            ->assertSessionHasErrors('household_code');
        $this->actingAs($this->assessor)->from('/damage/new')->post('/damage', $this->checklist(['photos' => [$this->photo()]]))
            ->assertSessionHasErrors('block_id');
        $this->actingAs($this->assessor)->from('/damage/new')->post('/damage', $this->checklist(['block_id' => $this->block->id, 'roof_damage_pct' => 140, 'photos' => [$this->photo()]]))
            ->assertSessionHasErrors('roof_damage_pct');
        $this->assertSame(0, DamageAssessment::count());
    }

    public function test_photo_gps_is_read_from_exif_when_present(): void
    {
        $fixture = base_path('tests/fixtures/gps.jpg');
        if (! is_file($fixture) || ! function_exists('exif_read_data')) {
            $this->markTestSkipped('EXIF fixture or extension not available.');
        }
        $assessment = $this->grading()->create($this->checklist(['block_id' => $this->block->id]), [new UploadedFile($fixture, 'gps.jpg', 'image/jpeg', null, true)], $this->assessor);
        $photo = $assessment->photos->first();
        $this->assertSame('exif', $photo->geo_source);
        $this->assertTrue($photo->hasLocation());
        $this->actingAs($this->assessor)->get("/damage/{$assessment->id}")->assertOk()->assertSee('photo GPS');
    }

    public function test_draft_can_be_regraded_and_finalising_sets_the_repair_request_severity(): void
    {
        $repair = ShelterRepairRequest::create(['code' => 'SR-00001', 'household_id' => $this->household->id, 'block_id' => $this->block->id, 'damage_type' => 'roof', 'severity' => 'minor', 'description' => 'Roof torn', 'status' => 'submitted', 'reported_by' => $this->field->id]);
        $assessment = $this->grading()->create($this->checklist(['shelter_repair_request_id' => $repair->id]), [$this->photo()], $this->assessor);
        $this->assertSame($this->household->id, $assessment->household_id);  // taken from the request

        $this->actingAs($this->assessor)->put("/damage/{$assessment->id}", $this->checklist(['roof_damage_pct' => 100, 'wall_damage_pct' => 90, 'structure' => 'collapsing', 'water' => 'flooded', 'exposure' => 'slope']))->assertRedirect();
        $this->assertSame(DamageGrade::Destroyed, $assessment->fresh()->grade);

        $this->actingAs($this->assessor)->post("/damage/{$assessment->id}/finalise")->assertRedirect()->assertSessionHas('success');
        $assessment->refresh();
        $this->assertSame('final', $assessment->status);
        $this->assertSame('critical', $repair->fresh()->severity);
        $this->assertSame('damage_graded', $repair->events()->latest('id')->first()->action);

        // Final: no more edits, photos or second finalisation.
        $this->actingAs($this->assessor)->put("/damage/{$assessment->id}", $this->checklist())->assertForbidden();
        $this->actingAs($this->assessor)->post("/damage/{$assessment->id}/photos", ['photos' => [$this->photo()]])->assertForbidden();
        $this->actingAs($this->assessor)->post("/damage/{$assessment->id}/finalise")->assertForbidden();
        $this->actingAs($this->field)->get("/repairs/{$repair->id}")->assertOk()->assertSee('DA-00001');
    }

    public function test_finalising_needs_a_photo_and_closed_requests_are_left_alone(): void
    {
        $assessment = $this->grading()->create($this->checklist(['block_id' => $this->block->id]), [], $this->assessor);
        $this->actingAs($this->assessor)->from("/damage/{$assessment->id}")->post("/damage/{$assessment->id}/finalise")->assertRedirect("/damage/{$assessment->id}")->assertSessionHasErrors('photos');
        $this->assertSame('draft', $assessment->fresh()->status);

        $closed = ShelterRepairRequest::create(['code' => 'SR-00002', 'household_id' => $this->household->id, 'block_id' => $this->block->id, 'damage_type' => 'roof', 'severity' => 'minor', 'description' => 'Done', 'status' => 'completed', 'reported_by' => $this->field->id]);
        $graded = $this->grading()->create($this->checklist(['shelter_repair_request_id' => $closed->id]), [$this->photo()], $this->assessor);
        $this->grading()->finalise($graded, $this->assessor);
        $this->assertSame('minor', $closed->fresh()->severity); // completed request keeps its history
    }

    public function test_photo_limit_and_permissions(): void
    {
        $assessment = $this->grading()->create($this->checklist(['block_id' => $this->block->id]), [$this->photo()], $this->field);
        $tooMany = array_map(fn ($i) => $this->photo("p{$i}.jpg"), range(1, (int) config('damage.max_photos')));
        $this->actingAs($this->field)->from("/damage/{$assessment->id}")->post("/damage/{$assessment->id}/photos", ['photos' => $tooMany])->assertSessionHasErrors('photos');
        $this->actingAs($this->field)->post("/damage/{$assessment->id}/photos", ['photos' => [$this->photo('p2.jpg')]])->assertRedirect();
        $this->assertSame(2, $assessment->photos()->count());

        $this->actingAs($this->warehouse)->get('/damage/new')->assertForbidden();
        $this->actingAs($this->warehouse)->post('/damage', $this->checklist(['block_id' => $this->block->id, 'photos' => [$this->photo()]]))->assertForbidden();
        $this->actingAs($this->field)->post("/damage/{$assessment->id}/finalise")->assertForbidden(); // field officers record, assessors finalise
        $this->actingAs($this->coordinator)->post("/damage/{$assessment->id}/finalise")->assertRedirect();
        $this->assertSame('final', $assessment->fresh()->status);
        $this->actingAs($this->warehouse)->get("/damage/{$assessment->id}")->assertOk(); // everyone can read
    }

    public function test_overview_counts_final_grades_per_block_and_dashboard_shows_severe_shelters(): void
    {
        $other = Block::factory()->create(['code' => 'B-03']);
        foreach ([[$this->block, 100, 100, 'collapsing'], [$this->block, 50, 30, 'stable'], [$other, 10, 5, 'stable']] as [$block, $roof, $wall, $structure]) {
            $a = $this->grading()->create($this->checklist(['block_id' => $block->id, 'roof_damage_pct' => $roof, 'wall_damage_pct' => $wall, 'structure' => $structure, 'water' => 'dry']), [$this->photo()], $this->assessor);
            $this->grading()->finalise($a, $this->assessor);
        }
        $this->grading()->create($this->checklist(['block_id' => $other->id, 'roof_damage_pct' => 100, 'wall_damage_pct' => 100]), [$this->photo()], $this->assessor); // draft: not counted

        $rows = $this->grading()->byBlock();
        $this->assertSame('B-06', $rows->first()['block']->code);
        $this->assertSame(DamageGrade::Destroyed, $rows->first()['worst']);
        $this->assertEquals(['destroyed' => 1, 'major' => 0, 'moderate' => 0, 'minor' => 1], array_intersect_key($rows->first()['counts'], array_flip(['destroyed', 'major', 'moderate', 'minor'])));

        $this->actingAs($this->field)->get('/damage')->assertOk()->assertSee('By block')->assertSee('B-06')->assertSee('Destroyed');
        $this->actingAs($this->field)->get('/damage?grade=destroyed&status=final')->assertOk()->assertSee('DA-00001')->assertDontSee('DA-00003');
        $this->actingAs($this->field)->get('/dashboard')->assertOk()->assertSee('Severely damaged shelters')->assertSee('1 destroyed and still occupied');
    }

    public function test_photo_model_adjusts_the_score_when_the_ml_service_is_configured(): void
    {
        config(['ml.url' => 'http://ml.test']);
        Http::fake(['ml.test/damage' => Http::sequence()
            ->push(['adjustment' => 8, 'photos' => [['damage_visible' => 'high', 'brightness' => 0.4]], 'model' => 'sklearn-gradient-boosting',
                'reasons' => [['factor' => 'Photo model', 'note' => 'visible damage 81 vs checklist 54: 40% open sky', 'points' => 8]]])
            ->push('down', 503)
            ->push(['adjustment' => 0, 'photos' => [[]], 'reasons' => [['factor' => 'Photos', 'note' => 'consistent with the checklist (visible damage 52, checklist 54)', 'points' => 0]]])]);

        $remote = $this->grading()->create($this->checklist(['block_id' => $this->block->id]), [$this->photo()], $this->assessor);
        $this->assertSame('ml-service', $remote->method);
        $this->assertEquals(8.0, $remote->photo_adjustment);
        $this->assertEquals(62.0, $remote->score);           // 54 + 8
        $this->assertSame(['Photo model', 'visible damage 81 vs checklist 54: 40% open sky', 8], [collect($remote->drivers)->last()['factor'], collect($remote->drivers)->last()['value'], (int) collect($remote->drivers)->last()['points']]);
        $this->assertSame('high', $remote->photos->first()->features['damage_visible']);
        Http::assertSent(fn ($r) => $r->url() === 'http://ml.test/damage' && (int) $r['checklist']['roof_damage_pct'] === 80 && count($r['photos']) === 1);

        $local = $this->grading()->create($this->checklist(['block_id' => $this->block->id]), [$this->photo()], $this->assessor);
        $this->assertSame('checklist', $local->method);
        $this->assertEquals(54.0, $local->score);

        // The photos agree with the checklist: the score stays, and the grade page still says the photos were looked at.
        $agreed = $this->grading()->create($this->checklist(['block_id' => $this->block->id]), [$this->photo()], $this->assessor);
        $this->assertSame(['ml-service', 54.0, 0.0], [$agreed->method, (float) $agreed->score, (float) $agreed->photo_adjustment]);
        $this->assertStringStartsWith('consistent with the checklist', collect($agreed->drivers)->last()['value']);
        $this->actingAs($this->assessor)->get("/damage/{$agreed->id}")->assertOk()->assertSee('checklist + photo model')->assertSee('consistent with the checklist');
    }
}
