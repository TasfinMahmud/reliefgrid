<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\DamageAssessment;
use App\Models\DamagePhoto;
use App\Models\DataAccessLog;
use App\Models\FuelEnrolment;
use App\Models\Household;
use App\Models\ReforestationPlot;
use App\Models\ReportShare;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Services\AccessReviewService;
use App\Services\FuelService;
use App\Services\ReforestationService;
use App\Support\Csv;
use App\Support\EvidencePhotos;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Guards for qualities that cut across the features: pages that stay fast as the data grows, exports
 * and photos that cannot leak, an audit trail that cannot be lost, record codes that cannot collide,
 * dates that have to make sense, and templates that stay accessible.
 */
class QualityGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $field;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@reliefgrid.test')->firstOrFail();
        $this->field = User::where('email', 'field@reliefgrid.test')->firstOrFail();
    }

    private function queriesFor(string $uri, ?User $user): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        ($user ? $this->actingAs($user) : $this)->get($uri)->assertOk();
        DB::getEventDispatcher()->forget(QueryExecuted::class);

        return $count;
    }

    // ------------------------------------------------------------------
    // Speed
    // ------------------------------------------------------------------

    public function test_pages_do_not_run_more_queries_when_there_are_more_plots_and_blocks(): void
    {
        $donor = '/reports/donor/'.ReportShare::active()->firstOrFail()->token;
        $before = ['/reforestation' => $this->queriesFor('/reforestation', $this->admin), '/reports' => $this->queriesFor('/reports', $this->admin), $donor => $this->queriesFor($donor, null)];

        $service = app(ReforestationService::class);
        foreach (range(1, 4) as $n) {
            $block = Block::factory()->create(['code' => 'B-9'.$n]);          // the seeded blocks are B-01 … B-06
            Household::factory()->count(2)->create(['block_id' => $block->id]);
            for ($i = 0; $i < 3; $i++) {
                $plot = $service->createPlot(['block_id' => $block->id, 'name' => "Plot {$i}", 'purpose' => 'woodlot', 'area_ha' => 1], $this->admin);
                $service->recordPlanting($plot, ['planted_on' => now()->subDays(60)->toDateString(), 'species' => 'Neem', 'seedlings' => 200], $this->admin);
                $service->recordSurvey($plot, ['surveyed_on' => now()->subDays(5)->toDateString(), 'sampled' => 50, 'alive' => 40], $this->admin);
            }
        }

        foreach ($before as $uri => $queries) {
            $this->assertLessThanOrEqual($queries, $this->queriesFor($uri, str_contains($uri, 'donor') ? null : $this->admin), "{$uri} must not cost more queries with 12 more plots and 4 more blocks");
        }
        $this->assertLessThan(60, $before['/reforestation']);
        $this->assertLessThan(120, $before['/reports']);
    }

    // ------------------------------------------------------------------
    // Nothing leaks
    // ------------------------------------------------------------------

    public function test_a_csv_export_never_carries_a_live_spreadsheet_formula(): void
    {
        $this->assertSame("'=1+1", Csv::cell('=1+1'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame("'-cmd", Csv::cell('-cmd'));
        $this->assertSame('-5', Csv::cell('-5'));          // a number stays a number
        $this->assertSame(12.5, Csv::cell(12.5));
        $this->assertSame('B-03 – Riverside', Csv::cell('B-03 – Riverside'));

        $evil = User::factory()->create(['name' => '=HYPERLINK("http://evil.example","click")']);
        DataAccessLog::create(['user_id' => $evil->id, 'route' => 'households.show', 'action' => 'Viewed household', 'subject_type' => 'Household', 'subject_id' => 1, 'subject_label' => 'HH-000001', 'accessed_at' => now()]);
        $csv = $this->actingAs($this->admin)->get('/access/log/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("\"'=HYPERLINK(", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK(', $csv);
    }

    public function test_damage_and_repair_photos_are_only_served_to_signed_in_staff(): void
    {
        $assessment = DamageAssessment::has('photos')->firstOrFail();
        $photo = $assessment->photos()->firstOrFail();
        $this->assertStringContainsString("/damage/{$assessment->id}/photos/{$photo->id}", $photo->url());
        $this->assertFalse(Storage::disk('public')->exists($photo->path), 'nothing is written to the public disk');
        $this->assertTrue(EvidencePhotos::disk()->exists($photo->path));

        $this->get($photo->url())->assertRedirect('/login');
        $this->actingAs($this->field)->get($photo->url())->assertOk()->assertHeader('Cache-Control', 'max-age=3600, private');
        $other = DamageAssessment::whereKeyNot($assessment->id)->firstOrFail();
        $this->actingAs($this->field)->get("/damage/{$other->id}/photos/{$photo->id}")->assertNotFound();

        // a file left in the public folder by an earlier version is moved to the private disk on first use
        Storage::disk('public')->put('damage-photos/legacy/old.jpg', 'old-bytes');
        $legacy = DamagePhoto::create(['damage_assessment_id' => $assessment->id, 'path' => 'damage-photos/legacy/old.jpg', 'original_name' => 'old.jpg', 'uploaded_by' => $this->field->id]);
        $this->actingAs($this->field)->get($legacy->url())->assertOk();
        $this->assertFalse(Storage::disk('public')->exists($legacy->path));
        $this->assertTrue(EvidencePhotos::disk()->exists($legacy->path));
        EvidencePhotos::disk()->delete($legacy->path);
        $this->assertFalse(EvidencePhotos::exists('../.env'));
    }

    public function test_the_public_donor_page_is_rate_limited_and_hides_small_sensitive_counts(): void
    {
        $share = ReportShare::active()->firstOrFail();
        $internal = $this->actingAs($this->admin)->get('/reports/print?period=custom&from='.$share->period_from->toDateString().'&to='.$share->period_to->toDateString())->assertOk();
        $internal->assertSee('Data protection')->assertDontSee('fewer than 5');
        auth()->logout();

        config(['reporting.donor.requests_per_minute' => 3]);
        $page = $this->get($share->url())->assertOk();
        $page->assertDontSee('Data protection')->assertSee('fewer than 5');
        $this->get($share->url())->assertOk();
        $this->get(route('reports.donor.export', $share->token))->assertOk();
        $this->get($share->url())->assertStatus(429);
    }

    // ------------------------------------------------------------------
    // Nothing is lost, nothing collides
    // ------------------------------------------------------------------

    public function test_a_failure_of_the_access_log_is_reported_and_the_page_still_opens(): void
    {
        Exceptions::fake();
        $this->mock(AccessReviewService::class, fn ($mock) => $mock->shouldReceive('logRequest')->andThrow(new \RuntimeException('disk full')));

        $this->actingAs($this->field)->get('/households/'.Household::firstOrFail()->id)->assertOk();

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'disk full');
    }

    public function test_record_codes_come_from_the_row_itself_so_two_saves_cannot_collide(): void
    {
        $service = app(ReforestationService::class);
        $attributes = ['block_id' => Block::firstOrFail()->id, 'name' => 'Race', 'purpose' => 'woodlot', 'area_ha' => 1];
        $guess = ReforestationPlot::nextCode();          // what both of two simultaneous saves used to be given
        $first = $service->createPlot($attributes, $this->admin);
        $second = $service->createPlot($attributes, $this->admin);

        $this->assertSame($guess, $first->code);
        $this->assertSame(ReforestationPlot::codeFor($first->id), $first->fresh()->code);
        $this->assertSame(ReforestationPlot::codeFor($second->id), $second->fresh()->code);
        $this->assertNotSame($first->code, $second->code);
        $this->assertSame(0, ReforestationPlot::where('code', 'like', '~%')->count(), 'no placeholder is left behind');

        $imported = ReforestationPlot::create($attributes + ['code' => 'RP-OLD-7', 'status' => 'planned', 'created_by' => $this->admin->id]);
        $this->assertSame('RP-OLD-7', $imported->fresh()->code, 'a code given explicitly is kept');
    }

    // ------------------------------------------------------------------
    // Dates and states have to make sense
    // ------------------------------------------------------------------

    public function test_a_refill_cannot_be_dated_before_the_previous_one(): void
    {
        $fuel = app(FuelService::class);
        $household = Household::active()->whereNotIn('id', FuelEnrolment::pluck('household_id'))->firstOrFail();
        $enrolment = $fuel->enrol($household, ['enrolled_at' => now()->subDays(90)->toDateTimeString()], $this->field);
        $fuel->refill($enrolment, ['distributed_at' => now()->subDays(10)->toDateTimeString()], $this->field);

        try {
            $fuel->refill($enrolment, ['distributed_at' => now()->subDays(25)->toDateTimeString(), 'reason' => 'late paperwork'], $this->field);
            $this->fail('A refill dated before the previous one must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('distributed_at', $e->errors());
        }
        $this->assertSame(1, $enrolment->fresh()->refill_count);
        $this->assertEqualsWithDelta(10, $enrolment->fresh()->last_refill_at->diffInDays(now()), 0.01);
    }

    public function test_a_household_that_left_the_lpg_programme_can_be_enrolled_again(): void
    {
        $fuel = app(FuelService::class);
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->firstOrFail();
        $household = Household::active()->whereNotIn('id', FuelEnrolment::pluck('household_id'))->firstOrFail();
        $enrolment = $fuel->enrol($household, ['enrolled_at' => now()->subDays(200)->toDateTimeString()], $this->field);
        $fuel->exit($enrolment, 'moved to another camp', $coordinator);

        $this->actingAs($this->field)->post('/fuel', ['household_code' => $household->code])->assertRedirect("/fuel/{$enrolment->id}")->assertSessionHas('success');
        $enrolment->refresh();
        $this->assertTrue($enrolment->isActive());
        $this->assertNull($enrolment->exited_at);
        $this->assertStringContainsString('moved to another camp', $enrolment->notes);
        $this->assertSame(2, $enrolment->distributions()->where('type', 'starter_kit')->count());
        $this->assertSame(1, FuelEnrolment::where('household_id', $household->id)->count());

        $this->actingAs($this->field)->post('/fuel', ['household_code' => $household->code])->assertSessionHasErrors('household_code');   // already enrolled now
    }

    public function test_a_survey_cannot_be_dated_before_the_first_planting(): void
    {
        $service = app(ReforestationService::class);
        $plot = $service->createPlot(['block_id' => Block::firstOrFail()->id, 'name' => 'Dates', 'purpose' => 'woodlot', 'area_ha' => 1], $this->admin);
        $service->recordPlanting($plot, ['planted_on' => now()->subDays(5)->toDateString(), 'species' => 'Neem', 'seedlings' => 100], $this->admin);

        $this->actingAs($this->field)->post("/reforestation/plots/{$plot->id}/surveys", ['surveyed_on' => now()->subDays(40)->toDateString(), 'sampled' => 50, 'alive' => 45])
            ->assertSessionHasErrors('surveyed_on');
        $this->assertSame(0, $plot->surveys()->count());
        // a form sent back with a broken "issues" value still shows the page
        $this->actingAs($this->field)->from("/reforestation/plots/{$plot->id}")->post("/reforestation/plots/{$plot->id}/surveys", ['surveyed_on' => now()->toDateString(), 'sampled' => 10, 'alive' => 5, 'issues' => 'drought'])
            ->assertRedirect("/reforestation/plots/{$plot->id}");
        $this->actingAs($this->field)->get("/reforestation/plots/{$plot->id}")->assertOk();
    }

    // ------------------------------------------------------------------
    // Input and templates
    // ------------------------------------------------------------------

    public function test_vendor_and_vehicle_forms_validate_save_and_refuse_people_without_the_right(): void
    {
        $this->actingAs($this->admin)->post('/cash/vendors', ['code' => 'V-NEW', 'name' => 'Corner shop', 'phone' => 'not a phone'])->assertSessionHasErrors('phone');
        $this->actingAs($this->admin)->post('/cash/vendors', ['code' => 'V-NEW', 'name' => 'Corner shop', 'phone' => '01712 345678', 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $vendor = Vendor::where('code', 'V-NEW')->firstOrFail();
        $this->actingAs($this->admin)->put("/cash/vendors/{$vendor->id}", ['code' => 'V-NEW', 'name' => 'Corner shop and bakery', 'is_active' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Corner shop and bakery', $vendor->fresh()->name);
        $this->actingAs($this->field)->post('/cash/vendors', [])->assertForbidden();          // forbidden comes before the validation errors

        $type = array_key_first(Vehicle::TYPES);
        $this->actingAs($this->admin)->post('/vehicles', ['registration_number' => 'dhaka metro 11-2233', 'type' => 'spaceship'])->assertSessionHasErrors('type');
        $this->actingAs($this->admin)->post('/vehicles', ['registration_number' => 'dhaka metro 11-2233', 'type' => $type, 'capacity_kg' => 1500])->assertSessionHasNoErrors()->assertRedirect();
        $vehicle = Vehicle::where('registration_number', 'DHAKA METRO 11-2233')->firstOrFail();
        $this->actingAs($this->admin)->put("/vehicles/{$vehicle->id}", ['registration_number' => 'DHAKA METRO 11-2233', 'type' => $type, 'capacity_kg' => 2000])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(2000, $vehicle->fresh()->capacity_kg);
        $this->actingAs($this->field)->post('/vehicles', [])->assertForbidden();
    }

    public function test_a_malformed_filter_in_a_link_is_ignored_instead_of_breaking_the_list(): void
    {
        foreach (['/households', '/damage', '/fuel', '/reforestation', '/grievances', '/repairs', '/access'] as $list) {
            $this->actingAs($this->admin)->get($list.'?status[]=x&block[a][b]=1&q='.str_repeat('a', 5000))->assertOk();
        }
        $this->actingAs($this->admin)->get('/access/log?from=not-a-date')->assertSessionHasErrors('from');
    }

    public function test_templates_keep_form_controls_and_images_named_and_never_print_raw_html(): void
    {
        $problems = [];
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($views as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            $name = str_replace(resource_path('views').'/', '', $file->getPathname());
            $pattern = fn (string $element) => '/<'.$element.'\b(?:[^>"]|"[^"]*")*>/';      // attribute values may contain ">" ({{ $a->b }})
            if (preg_match_all($pattern('select'), $source, $selects)) {
                foreach ($selects[0] as $tag) {
                    if (! str_contains($tag, 'aria-label') && ! preg_match('/\bid="/', $tag)) {
                        $problems[] = "{$name}: a <select> without an id (for its label) or an aria-label";
                    }
                }
            }
            if (preg_match_all($pattern('img'), $source, $images)) {
                foreach ($images[0] as $tag) {
                    if (! preg_match('/\balt="[^"]+"/', $tag)) {
                        $problems[] = "{$name}: an <img> without alternative text";
                    }
                }
            }
            if (str_contains($source, '{!!')) {
                $problems[] = "{$name}: unescaped output ({!! !!})";
            }
        }
        $this->assertSame([], $problems, implode("\n", $problems));
    }
}
