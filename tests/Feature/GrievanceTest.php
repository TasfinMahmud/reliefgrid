<?php

namespace Tests\Feature;

use App\Enums\GrievanceStatus;
use App\Models\Block;
use App\Models\Grievance;
use App\Models\GrievanceAction;
use App\Models\Household;
use App\Models\User;
use App\Services\GrievanceService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Feature 11 – Grievance resolution and accountability loop.
 */
class GrievanceTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $officer;

    private User $coordinator;

    private User $admin;

    private Household $household;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create(['name' => 'Help desk']);
        $this->officer = User::factory()->fieldOfficer()->create(['name' => 'Case officer']);
        $this->coordinator = User::factory()->coordinator()->create(['name' => 'Nadia Coordinator']);
        $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
        $this->household = Household::factory()->create(['block_id' => Block::factory()->create()->id]);
    }

    private function register(array $overrides = [], ?User $as = null): Grievance
    {
        $this->actingAs($as ?? $this->field)->post('/grievances', array_merge([
            'channel' => 'help_desk', 'language' => 'bn', 'category' => 'assistance', 'urgency' => 'high',
            'subject' => 'Rice ration was short', 'description' => 'The family received 30 kg instead of 36 kg on Monday.',
            'household_code' => $this->household->code,
        ], $overrides))->assertSessionHasNoErrors();

        return Grievance::latest('id')->firstOrFail();
    }

    private function assigned(array $overrides = []): Grievance
    {
        $grievance = $this->register($overrides);
        $this->actingAs($this->coordinator)->post("/grievances/{$grievance->id}/assign", ['assigned_to' => $this->officer->id])->assertSessionHasNoErrors();

        return $grievance->fresh();
    }

    public function test_registering_sets_the_deadline_from_urgency_and_logs_it(): void
    {
        $this->freezeSecond();
        $critical = $this->register(['urgency' => 'critical']);
        $low = $this->register(['urgency' => 'low']);

        $this->assertSame('GRV-00001', $critical->code);
        $this->assertSame(GrievanceStatus::Open, $critical->status);
        $this->assertTrue($critical->due_at->equalTo(now()->addHours(24)));
        $this->assertTrue($low->due_at->equalTo(now()->addDays(14)));
        $this->assertSame($this->household->id, $critical->household_id);
        $this->assertSame($this->household->block_id, $critical->block_id);
        $this->assertSame('received', $critical->actions()->first()->type);
    }

    public function test_validation_and_anonymous_complaints(): void
    {
        $this->actingAs($this->field)->post('/grievances', ['channel' => 'help_desk', 'language' => 'bn', 'category' => 'assistance', 'urgency' => 'high', 'subject' => 'x', 'description' => 'short'])
            ->assertSessionHasErrors(['subject', 'description']);
        $this->actingAs($this->field)->post('/grievances', ['channel' => 'help_desk', 'language' => 'bn', 'category' => 'assistance', 'urgency' => 'high', 'subject' => 'Ration short', 'description' => 'Long enough description', 'household_code' => 'HH-999999'])
            ->assertSessionHasErrors('household_code');

        $anonymous = $this->register(['anonymous' => 1, 'complainant_name' => 'Should not be stored', 'complainant_contact' => '0170000000']);
        $this->assertTrue($anonymous->anonymous);
        $this->assertNull($anonymous->complainant_name);
        $this->assertNull($anonymous->household_id);
    }

    public function test_assignment_and_actions_are_timestamped_and_move_the_case_forward(): void
    {
        $grievance = $this->assigned();
        $this->assertSame(GrievanceStatus::Assigned, $grievance->status);

        // Field staff who are not assigned cannot act or assign.
        $this->actingAs($this->field)->post("/grievances/{$grievance->id}/actions", ['kind' => 'action', 'note' => 'Trying to help'])->assertForbidden();
        $this->actingAs($this->field)->post("/grievances/{$grievance->id}/assign", ['assigned_to' => $this->field->id])->assertForbidden();

        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/actions", ['kind' => 'action', 'note' => 'Checked the distribution record: 30 kg issued.'])->assertSessionHasNoErrors();
        $this->assertSame(GrievanceStatus::InProgress, $grievance->fresh()->status);

        $types = $grievance->actions()->pluck('type')->all();
        $this->assertSame(['action', 'assigned', 'received'], $types);
        $this->assertTrue($grievance->actions()->whereNull('created_at')->doesntExist());
    }

    public function test_a_case_cannot_be_closed_without_a_response_delivered_to_the_complainant(): void
    {
        $grievance = $this->assigned();

        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/close")->assertForbidden();
        $this->expectsValidationErrorFromService(fn () => app(GrievanceService::class)->close($grievance->fresh(), $this->coordinator));

        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/respond", [
            'response_text' => 'The missing 6 kg will be given at the next session; the counter scale was recalibrated.',
            'response_channel' => 'in_person', 'response_delivered_at' => now()->format('Y-m-d H:i'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(GrievanceStatus::Responded, $grievance->fresh()->status);

        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/close", ['closure_note' => 'Complainant satisfied'])->assertSessionHasNoErrors();
        $grievance->refresh();
        $this->assertSame(GrievanceStatus::Closed, $grievance->status);
        $this->assertNotNull($grievance->response_delivered_at);

        // Closed cases accept no more actions.
        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/actions", ['kind' => 'note', 'note' => 'Late note'])->assertForbidden();
    }

    public function test_response_needs_an_assigned_officer_and_a_valid_delivery_time(): void
    {
        $grievance = $this->register();
        $this->actingAs($this->coordinator)->post("/grievances/{$grievance->id}/respond", [
            'response_text' => 'We are looking into it carefully.', 'response_channel' => 'phone', 'response_delivered_at' => now()->format('Y-m-d H:i'),
        ])->assertForbidden();

        $grievance = $this->assigned();
        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/respond", [
            'response_text' => 'We are looking into it carefully.', 'response_channel' => 'phone', 'response_delivered_at' => now()->addDay()->format('Y-m-d H:i'),
        ])->assertSessionHasErrors('response_delivered_at');
    }

    public function test_overdue_cases_escalate_automatically_to_a_coordinator_then_an_admin(): void
    {
        $grievance = $this->assigned(['urgency' => 'critical']); // 24 h deadline

        $this->travel(25)->hours();
        $this->artisan('grievances:escalate')->expectsOutputToContain('Escalated 1')->assertSuccessful();

        $grievance->refresh();
        $this->assertSame(1, $grievance->escalation_level);
        $this->assertSame($this->coordinator->id, $grievance->assigned_to);
        $this->assertTrue($grievance->due_at->isFuture());
        $escalation = GrievanceAction::where('grievance_id', $grievance->id)->where('type', 'escalated')->sole();
        $this->assertNull($escalation->user_id); // done by the system
        $this->assertStringContainsString('Case officer', $escalation->note);

        // Running again before the new deadline does nothing.
        $this->artisan('grievances:escalate')->expectsOutputToContain('No overdue')->assertSuccessful();

        $this->travel(25)->hours();
        app(GrievanceService::class)->escalateOverdue();
        $grievance->refresh();
        $this->assertSame(2, $grievance->escalation_level);
        $this->assertSame($this->admin->id, $grievance->assigned_to);

        // Level 2 is the top: no further escalation.
        $this->travel(25)->hours();
        $this->assertSame(0, app(GrievanceService::class)->escalateOverdue());
    }

    public function test_responded_cases_are_never_escalated(): void
    {
        $grievance = $this->assigned(['urgency' => 'critical']);
        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/respond", [
            'response_text' => 'Replacement ration confirmed for Thursday.', 'response_channel' => 'phone', 'response_delivered_at' => now()->format('Y-m-d H:i'),
        ]);
        $this->travel(3)->days();

        $this->assertSame(0, app(GrievanceService::class)->escalateOverdue());
        $this->assertSame(0, $grievance->fresh()->escalation_level);
    }

    public function test_escalation_runs_on_the_scheduler(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command);
        $this->assertTrue($events->contains(fn ($c) => str_contains((string) $c, 'grievances:escalate')));
    }

    public function test_sensitive_cases_are_visible_only_to_the_people_involved(): void
    {
        $sensitive = $this->register(['category' => 'staff_conduct', 'subject' => 'Volunteer asked for money', 'description' => 'A volunteer at the counter asked for 200 taka.']);
        $other = User::factory()->fieldOfficer()->create();

        $this->actingAs($other)->get("/grievances/{$sensitive->id}")->assertForbidden();
        $this->actingAs($other)->get('/grievances')->assertOk()->assertDontSee('Volunteer asked for money');
        $this->actingAs($this->field)->get("/grievances/{$sensitive->id}")->assertOk();      // received it
        $this->actingAs($this->coordinator)->get("/grievances/{$sensitive->id}")->assertOk(); // management
    }

    public function test_management_can_reopen_with_a_new_deadline(): void
    {
        $grievance = $this->assigned();
        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/respond", ['response_text' => 'The ration will be topped up.', 'response_channel' => 'in_person', 'response_delivered_at' => now()->format('Y-m-d H:i')]);
        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/close");
        $this->travel(5)->days();

        $this->actingAs($this->officer)->post("/grievances/{$grievance->id}/reopen", ['reason' => 'Complainant says nothing was delivered'])->assertForbidden();
        $this->actingAs($this->coordinator)->post("/grievances/{$grievance->id}/reopen", ['reason' => 'Complainant says nothing was delivered'])->assertSessionHasNoErrors();

        $grievance->refresh();
        $this->assertSame(GrievanceStatus::InProgress, $grievance->status);
        $this->assertNull($grievance->response_text);
        $this->assertTrue($grievance->due_at->isFuture());
    }

    public function test_grievance_pages_render(): void
    {
        $grievance = $this->assigned();
        $this->actingAs($this->officer)->get('/grievances')->assertOk()->assertSee($grievance->code);
        $this->actingAs($this->officer)->get("/grievances/{$grievance->id}")->assertOk()->assertSee('Accountability trail');
        $this->actingAs($this->field)->get('/grievances/create')->assertOk();
        $this->actingAs($this->officer)->get('/dashboard')->assertOk()->assertSee('My grievance cases');
        $this->actingAs($this->coordinator)->post('/grievances/escalate')->assertRedirect('/grievances');
    }

    private function expectsValidationErrorFromService(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }
    }
}
