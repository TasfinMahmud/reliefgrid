<?php

namespace Tests\Feature;

use App\Enums\AccessFlagStatus;
use App\Models\Block;
use App\Models\DataAccessFlag;
use App\Models\DataAccessLog;
use App\Models\Household;
use App\Models\User;
use App\Services\AccessReviewService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Features\Feature19AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Feature 19 – Data-access review (privacy audit).
 */
class DataAccessReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private User $admin;

    private Block $block;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:30:00'));   // a working-hours "now", so the off-hours rule only fires where the test intends
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->admin = User::factory()->admin()->create();
        $this->block = Block::factory()->create(['code' => 'B-01']);
    }

    private function service(): AccessReviewService
    {
        return app(AccessReviewService::class);
    }

    private function log(User $user, Carbon $at, string $type = 'Household', int $id = 1, string $route = 'households.show', bool $sensitive = false, bool $export = false): DataAccessLog
    {
        return DataAccessLog::create(['user_id' => $user->id, 'route' => $route, 'action' => config('access.logged_routes')[$route]['label'] ?? $route, 'subject_type' => $type, 'subject_id' => $id,
            'subject_label' => sprintf('%s-%05d', strtoupper(substr($type, 0, 2)), $id), 'sensitive' => $sensitive, 'export' => $export, 'ip' => '10.0.0.1', 'accessed_at' => $at]);
    }

    public function test_opening_a_household_page_is_logged_with_the_record_code_but_other_pages_are_not(): void
    {
        $household = Household::factory()->create(['block_id' => $this->block->id, 'head_name' => 'Rahima Unique']);

        $this->actingAs($this->field)->get(route('households.show', $household))->assertOk();
        $this->actingAs($this->field)->get(route('households.edit', $household))->assertOk();
        $this->actingAs($this->field)->get(route('dashboard'))->assertOk();
        $this->actingAs($this->field)->get('/households/999999')->assertNotFound();

        $this->actingAs($this->field)->from(route('households.edit', $household))->put(route('households.update', $household), ['head_name' => ''])->assertSessionHasErrors();
        $this->assertSame(2, DataAccessLog::count(), 'a rejected form is not logged as an update');
        $log = DataAccessLog::orderBy('id')->first();
        $this->assertSame([$this->field->id, 'households.show', 'Viewed household', 'Household', $household->id, $household->code, false], [$log->user_id, $log->route, $log->action, $log->subject_type, $log->subject_id, $log->subject_label, $log->sensitive]);
        $this->assertStringNotContainsString('Rahima', json_encode($log->toArray()), 'names are never written to the log');
        $this->assertSame('Opened household for editing', DataAccessLog::orderByDesc('id')->first()->action);
        $this->assertSame(route('households.show', $household), $log->subjectUrl());
    }

    public function test_bulk_browsing_is_flagged_above_the_threshold_and_the_review_is_idempotent(): void
    {
        $threshold = (int) config('access.rules.bulk.threshold');
        $start = Carbon::parse('2026-12-09 14:05:00');
        foreach (range(1, $threshold + 1) as $i) {
            $this->log($this->field, $start->copy()->addMinutes($i), 'Household', $i);
        }
        foreach (range(1, $threshold) as $i) {   // another user stays at the threshold: not flagged
            $this->log($this->coordinator, $start->copy()->addMinutes($i), 'Household', $i);
        }

        $this->assertSame(1, $this->service()->review($start->copy()->startOfDay(), $start->copy()->endOfDay()));
        $flag = DataAccessFlag::first();
        $this->assertSame(['bulk', $this->field->id, $threshold + 1, '2026-12-09 14:00:00', '2026-12-09 14:59:59', 'AF-0001'], [$flag->rule, $flag->user_id, $flag->records, $flag->window_start->toDateTimeString(), $flag->window_end->toDateTimeString(), $flag->code]);
        $this->assertCount(12, $flag->details['sample']);
        $this->assertSame($threshold + 1, $flag->logs()->count());

        $this->service()->decide($flag, AccessFlagStatus::Justified, 'Verification before the distribution', $this->admin);
        $this->assertSame(0, $this->service()->review($start->copy()->startOfDay(), $start->copy()->endOfDay()), 'running again raises nothing new');
        $this->assertSame(AccessFlagStatus::Justified, $flag->fresh()->status, 'and keeps the decision');
        $this->assertSame(1, DataAccessFlag::count());
    }

    public function test_night_time_access_is_flagged_once_per_night(): void
    {
        $this->log($this->field, Carbon::parse('2026-12-08 23:30:00'), 'Household', 1);
        $this->log($this->field, Carbon::parse('2026-12-09 01:15:00'), 'Household', 2);
        $this->log($this->field, Carbon::parse('2026-12-09 09:00:00'), 'Household', 3);

        $this->service()->review(Carbon::parse('2026-12-08'), Carbon::parse('2026-12-10'));
        $this->assertSame(1, DataAccessFlag::count());
        $flag = DataAccessFlag::first();
        $this->assertSame(['off_hours', 2, '2026-12-08 22:00:00', '2026-12-09 05:59:59'], [$flag->rule, $flag->records, $flag->window_start->toDateTimeString(), $flag->window_end->toDateTimeString()]);
        $this->assertStringContainsString('22:00 and 6:00', $flag->ruleDescription());
    }

    public function test_many_sensitive_records_in_a_day_are_flagged_but_a_handful_is_not(): void
    {
        $threshold = (int) config('access.rules.sensitive_volume.threshold');
        $day = Carbon::parse('2026-12-09 10:00:00');
        foreach (range(1, $threshold) as $i) {
            $this->log($this->coordinator, $day->copy()->addMinutes($i), 'Grievance', $i, 'grievances.show', true);
        }
        $this->log($this->coordinator, $day->copy()->addMinutes(99), 'Grievance', 1, 'grievances.show', true);   // the same case again does not count twice
        $this->assertSame(0, $this->service()->review($day->copy()->startOfDay(), $day->copy()->endOfDay()));

        $this->log($this->coordinator, $day->copy()->addHours(2), 'Referral', 1, 'referrals.show', true);
        $this->assertSame(1, $this->service()->review($day->copy()->startOfDay(), $day->copy()->endOfDay()));
        $flag = DataAccessFlag::first();
        $this->assertSame(['sensitive_volume', $threshold + 1], [$flag->rule, $flag->records]);
        $this->assertSame($threshold + 2, $flag->logs()->count());
    }

    public function test_exporting_the_log_is_allowed_to_managers_only_and_is_itself_logged_and_flagged(): void
    {
        $this->log($this->field, now()->subHour(), 'Household', 7);
        $this->actingAs($this->field)->get(route('access.log.export'))->assertForbidden();
        $this->actingAs($this->field)->get(route('access.log'))->assertForbidden();

        $response = $this->actingAs($this->coordinator)->get(route('access.log.export', ['user' => $this->field->id]));
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('HO-00007', $response->streamedContent());

        $export = DataAccessLog::where('export', true)->first();
        $this->assertNotNull($export);
        $this->assertSame([$this->coordinator->id, 'access.log.export', true], [$export->user_id, $export->route, $export->sensitive]);
        $this->service()->review();
        $this->assertSame('export', DataAccessFlag::first()->rule);
    }

    public function test_managers_decide_on_flags_but_not_on_their_own_and_everyone_sees_their_own_trail(): void
    {
        $this->log($this->field, now()->subHours(3), 'Household', 1);
        $flag = DataAccessFlag::create(['code' => 'AF-0001', 'user_id' => $this->field->id, 'rule' => 'bulk', 'window_start' => now()->subHours(3)->startOfHour(), 'window_end' => now()->subHours(3)->endOfHour(), 'records' => 30, 'details' => ['sample' => ['Household HH-000001'], 'routes' => ['Viewed household' => 30]], 'status' => 'open', 'detected_at' => now()]);
        $own = DataAccessFlag::create(['code' => 'AF-0002', 'user_id' => $this->coordinator->id, 'rule' => 'export', 'window_start' => now()->startOfDay(), 'window_end' => now()->endOfDay(), 'records' => 1, 'details' => [], 'status' => 'open', 'detected_at' => now()]);

        $this->actingAs($this->field)->get(route('access.index'))->assertForbidden();
        $this->actingAs($this->field)->get(route('access.show', $flag))->assertForbidden();
        $this->actingAs($this->field)->post(route('access.decide', $flag), ['status' => 'dismissed'])->assertForbidden();

        $this->actingAs($this->coordinator)->get(route('access.index'))->assertOk()->assertSee('AF-0001')->assertSee('Bulk browsing');
        $this->actingAs($this->coordinator)->get(route('access.show', $flag))->assertOk()->assertSee('Household HH-000001');
        $this->actingAs($this->coordinator)->post(route('access.decide', $flag), ['status' => 'justified'])->assertSessionHasErrors('note');
        $this->actingAs($this->coordinator)->post(route('access.decide', $flag), ['status' => 'justified', 'note' => 'Pre-distribution verification visit'])->assertRedirect(route('access.show', $flag));
        $this->assertSame([AccessFlagStatus::Justified, $this->coordinator->id, 'Pre-distribution verification visit'], [$flag->fresh()->status, $flag->fresh()->reviewed_by, $flag->fresh()->review_note]);
        $this->actingAs($this->coordinator)->post(route('access.decide', $flag), ['status' => 'dismissed'])->assertForbidden('a decided flag is final');
        $this->actingAs($this->coordinator)->post(route('access.decide', $own), ['status' => 'dismissed'])->assertForbidden('nobody reviews their own access');
        $this->actingAs($this->admin)->post(route('access.decide', $own), ['status' => 'dismissed'])->assertRedirect();
        $this->assertSame(AccessFlagStatus::Dismissed, $own->fresh()->status);

        $this->log($this->coordinator, now()->subMinutes(5), 'Household', 2);
        $this->actingAs($this->field)->get(route('access.mine'))->assertOk()->assertSee('HO-00001')->assertDontSee('HO-00002')->assertSee('AF-0001')->assertSee('Pre-distribution verification visit');
        $this->actingAs($this->coordinator)->post(route('access.run'))->assertRedirect(route('access.index'))->assertSessionHas('success');
    }

    public function test_the_command_reviews_and_prunes_old_rows(): void
    {
        $this->log($this->field, now()->subDays((int) config('access.retention_days') + 1), 'Household', 1);
        $this->log($this->field, now()->subDay(), 'Household', 2);
        $this->log($this->field, now()->subHours(2), 'Household', 3);

        $this->artisan('access:review --prune')->expectsOutputToContain('Pruned 1 log row(s)')->assertSuccessful();
        $this->assertSame(2, DataAccessLog::count());
        $this->assertSame(0, DataAccessLog::where('subject_id', 1)->count());
    }

    public function test_the_dashboard_shows_flags_to_managers_and_their_own_trail_to_others(): void
    {
        $this->log($this->field, now()->subHour(), 'Household', 5);
        DataAccessFlag::create(['code' => 'AF-0001', 'user_id' => $this->field->id, 'rule' => 'off_hours', 'window_start' => now()->subDay()->setTime(22, 0), 'window_end' => now()->setTime(5, 59, 59), 'records' => 3, 'details' => [], 'status' => 'open', 'detected_at' => now()]);

        $this->actingAs($this->coordinator)->get(route('dashboard'))->assertOk()->assertSee('Access patterns to review')->assertSee('AF-0001')->assertSee('Access flags open');
        $this->actingAs($this->field)->get(route('dashboard'))->assertOk()->assertSee('Your recent record views')->assertSee('HO-00005')->assertSee('My record views')->assertDontSee('AF-0001');
    }

    public function test_the_demo_seeder_is_idempotent_and_raises_one_flag_per_rule(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(Feature19AccessSeeder::class);

        $this->assertGreaterThan(100, DataAccessLog::count());
        $this->assertSame(['bulk', 'export', 'off_hours', 'sensitive_volume'], DataAccessFlag::orderBy('rule')->pluck('rule')->all());
        $this->assertSame(3, DataAccessFlag::open()->count());
        $this->assertSame(AccessFlagStatus::Justified, DataAccessFlag::where('rule', 'sensitive_volume')->first()->status);
        $this->assertSame(0, DataAccessLog::whereNotNull('subject_label')->where('subject_label', 'like', '% %')->count(), 'labels are codes, never names');
    }
}
