<?php

namespace Tests\Feature;

use App\Models\Block;
use App\Models\Household;
use App\Models\ReportShare;
use App\Models\User;
use App\Services\ReportingService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Features\Feature20ReportingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Feature 20 – Coordination and donor dashboards with export.
 */
class ReportingTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private Block $north;

    private Block $south;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->north = Block::factory()->create(['code' => 'B-01', 'name' => 'Hillside North']);
        $this->south = Block::factory()->create(['code' => 'B-02', 'name' => 'Hillside South']);
    }

    private function reporting(): ReportingService
    {
        return app(ReportingService::class);
    }

    public function test_period_presets_resolve_to_date_ranges(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        $r = $this->reporting();

        $this->assertSame(['2026-12-01', '2026-12-11', 'December 2026'], [$r->period('this_month')['from']->toDateString(), $r->period('this_month')['to']->toDateString(), $r->period('this_month')['label']]);
        $this->assertSame(['2026-11-01', '2026-11-30'], [$r->period('last_month')['from']->toDateString(), $r->period('last_month')['to']->toDateString()]);
        $this->assertSame('2026-09-13', $r->period('quarter')['from']->toDateString());
        $this->assertSame('2025-12-12', $r->period('year')['from']->toDateString());
        $custom = $r->period('custom', '2026-10-15', '2026-10-01');
        $this->assertSame(['2026-10-01', '2026-10-15'], [$custom['from']->toDateString(), $custom['to']->toDateString()], 'reversed dates are swapped');
        $this->assertSame('this_month', $r->period('nonsense')['preset'], 'unknown presets fall back to the default');
        $this->assertSame('23:59:59', $r->period('all')['to']->format('H:i:s'));
        Carbon::setTestNow();
    }

    public function test_values_are_formatted_for_people_by_type(): void
    {
        $this->assertSame('12,345', ReportingService::format(['value' => 12345]));
        $this->assertSame('4,100', ReportingService::format(['value' => 4100.0, 'format' => 'money']));
        $this->assertSame('68.7', ReportingService::format(['value' => 68.7, 'format' => 'pct']));
        $this->assertSame('13,670', ReportingService::format(['value' => 13670.0, 'format' => 'decimal']));
        $this->assertSame('2.4', ReportingService::format(['value' => 2.4, 'format' => 'decimal']));
        $this->assertSame('Severe', ReportingService::format(['value' => 'Severe', 'format' => 'text']));
        $this->assertSame('—', ReportingService::format(['value' => null, 'format' => 'pct']), 'no data is a dash, never 0');
    }

    public function test_indicators_count_events_in_the_period_and_can_be_limited_to_a_block(): void
    {
        foreach (range(1, 3) as $n) {
            Household::factory()->create(['block_id' => $this->north->id, 'household_size' => 4, 'created_at' => now()->subDays(2)]);
        }
        foreach (range(1, 2) as $n) {
            Household::factory()->create(['block_id' => $this->south->id, 'household_size' => 3, 'created_at' => now()->subDays(40)]);
        }
        $from = now()->subDays(7)->startOfDay();
        $to = now()->endOfDay();

        $all = $this->reporting()->indicators($from, $to)->firstWhere('key', 'households');
        $by = collect($all['indicators'])->keyBy('key');
        $this->assertSame('Registration', $all['title']);
        $this->assertSame(5, $by['households.active']['value']);
        $this->assertSame(18, $by['households.people']['value']);
        $this->assertSame(3, $by['households.registered']['value'], 'only the households registered in the last week');

        $south = collect($this->reporting()->indicators($from, $to, $this->south->id)->firstWhere('key', 'households')['indicators'])->keyBy('key');
        $this->assertSame(2, $south['households.active']['value']);
        $this->assertSame(0, $south['households.registered']['value']);
        $this->assertNull($this->reporting()->indicators($from, $to, $this->south->id)->firstWhere('key', 'privacy'), 'the programme-wide data-protection section is never shown per block');
    }

    public function test_sections_only_appear_for_installed_features(): void
    {
        $sections = $this->reporting()->indicators(now()->subMonth(), now())->pluck('key');
        $this->assertContains('households', $sections);
        $this->assertSame(Schema::hasTable('grievances'), $sections->contains('accountability'));
        $this->assertSame(Schema::hasTable('fuel_enrolments'), $sections->contains('fuel'));
        $this->assertSame(Schema::hasTable('reforestation_plots'), $sections->contains('reforestation'));
        $this->assertSame(Schema::hasTable('data_access_flags'), $sections->contains('privacy'));

        $headline = $this->reporting()->headline(now()->subMonth(), now());
        $this->assertLessThanOrEqual(6, $headline->count());
        $this->assertSame('households.active', $headline->first()['key']);
    }

    public function test_block_table_and_csv_export_cover_every_block(): void
    {
        foreach (range(1, 2) as $n) {
            Household::factory()->create(['block_id' => $this->north->id, 'household_size' => 5]);
        }
        $rows = $this->reporting()->byBlock(now()->subMonth(), now());
        $this->assertSame(['B-01', 'B-02'], $rows->pluck('block.code')->all());
        $this->assertSame(2, $rows[0]['values']['households']);
        $this->assertSame(10, $rows[0]['values']['people']);
        $this->assertSame(0, $rows[1]['values']['households']);

        $response = $this->actingAs($this->field)->get(route('reports.export', ['period' => 'this_month']));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename=reliefgrid-report-', $response->headers->get('content-disposition'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Section,Indicator,Value,Unit,Note', $csv);
        $this->assertStringContainsString('Registration,"Active households",2', $csv);
        $this->assertStringContainsString('B-01,"Hillside North",2,10', $csv);
        $this->assertStringContainsString('B-02,"Hillside South",0,0', $csv);
    }

    public function test_the_dashboard_print_view_and_widget_work_for_every_staff_member(): void
    {
        Household::factory()->create(['block_id' => $this->north->id]);
        $this->actingAs($this->field)->get(route('reports.index', ['period' => 'quarter']))->assertOk()->assertSee('Coordination dashboard')->assertSee('Last 90 days')->assertSee('Hillside North');
        $this->actingAs($this->field)->get(route('reports.index', ['period' => 'custom', 'from' => '2026-01-01', 'to' => '2026-01-31', 'block' => $this->north->id]))->assertOk()->assertSee('01 Jan 2026 – 31 Jan 2026');
        $this->actingAs($this->field)->get(route('reports.print', ['period' => 'this_month']))->assertOk()->assertSee('Programme report')->assertSee('Print / save as PDF');
        $this->actingAs($this->field)->get(route('dashboard'))->assertOk()->assertSee('at a glance')->assertSee('Donor links active');
    }

    public function test_only_management_creates_donor_links_and_the_link_is_public_until_it_expires_or_is_revoked(): void
    {
        $this->actingAs($this->field)->post(route('reports.shares.store'), ['label' => 'x', 'period' => 'this_month', 'expires_in_days' => 30])->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('reports.shares.store'), ['label' => 'Donor update', 'period' => 'custom', 'expires_in_days' => 30])->assertSessionHasErrors(['from', 'to']);
        $this->actingAs($this->coordinator)->post(route('reports.shares.store'), ['label' => 'Donor update', 'period' => 'last_month', 'expires_in_days' => 14])
            ->assertRedirect(route('reports.index', ['period' => 'last_month']))->assertSessionHas('success');

        $share = ReportShare::first();
        $this->assertSame(40, strlen($share->token));
        $this->assertSame($this->coordinator->id, $share->created_by);
        $this->assertTrue($share->expires_at->between(now()->addDays(13), now()->addDays(15)));
        $this->assertSame(now()->subMonthNoOverflow()->startOfMonth()->toDateString(), $share->period_from->toDateString());

        $this->get(route('reports.donor', $share->token))->assertOk()->assertSee('Donor report')->assertSee('Donor update')->assertSee('Download CSV');
        $this->assertSame(1, $share->fresh()->views);
        $this->get(route('reports.donor.export', $share->token))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get(route('reports.donor', 'not-a-token'))->assertNotFound();

        $this->actingAs($this->field)->post(route('reports.shares.revoke', $share))->assertForbidden();
        $this->actingAs($this->coordinator)->post(route('reports.shares.revoke', $share))->assertRedirect(route('reports.index'));
        $this->get(route('reports.donor', $share->token))->assertNotFound();
        $this->get(route('reports.donor.export', $share->token))->assertNotFound();

        $expired = ReportShare::create(['token' => ReportShare::newToken(), 'label' => 'Old', 'period_from' => '2026-01-01', 'period_to' => '2026-01-31', 'created_by' => $this->coordinator->id, 'expires_at' => now()->subMinute()]);
        $this->get(route('reports.donor', $expired->token))->assertNotFound();
        $this->assertSame('Expired', $expired->statusLabel());
    }

    public function test_the_donor_page_shows_aggregates_only_and_never_a_name(): void
    {
        Household::factory()->create(['block_id' => $this->north->id, 'head_name' => 'Zubaida Uniquename', 'phone' => '01799999999']);
        $share = ReportShare::create(['token' => ReportShare::newToken(), 'label' => 'Consortium', 'block_id' => $this->north->id, 'period_from' => now()->startOfMonth()->toDateString(), 'period_to' => now()->toDateString(), 'created_by' => $this->coordinator->id, 'expires_at' => now()->addDay()]);

        $page = $this->get(route('reports.donor', $share->token))->assertOk()->assertSee('Hillside North')->assertSee('Active households');
        $page->assertDontSee('Zubaida Uniquename')->assertDontSee('01799999999')->assertDontSee($this->coordinator->name);
        $this->assertStringNotContainsString('Zubaida', $this->get(route('reports.donor.export', $share->token))->streamedContent());
        $this->assertStringNotContainsString('By block', $page->getContent(), 'a single-block link has no block table');
        $this->get('/reports')->assertRedirect(route('login'));
    }

    public function test_the_demo_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(Feature20ReportingSeeder::class);
        $this->assertSame(2, ReportShare::count());
        $this->assertSame(1, ReportShare::active()->count());
        $this->get(ReportShare::active()->first()->url())->assertOk()->assertSee('Monthly update for the donor consortium');
    }
}
