<?php

namespace Tests\Feature;

use App\Enums\ServiceCategory;
use App\Enums\ServiceStatus;
use App\Models\Block;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\User;
use App\Services\PartnerDirectoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature 8 – Partner service mapping.
 */
class PartnerServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $field;

    private User $coordinator;

    private Block $hill;

    private Block $valley;

    private Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->field = User::factory()->fieldOfficer()->create();
        $this->coordinator = User::factory()->coordinator()->create();
        $this->hill = Block::factory()->create(['code' => 'B-01', 'name' => 'Hillside']);
        $this->valley = Block::factory()->create(['code' => 'B-05', 'name' => 'Lower Valley']);
        $this->partner = $this->directory()->createPartner(['name' => 'Camp Health Partners', 'type' => 'ngo', 'focal_name' => 'Dr. Farhana']);
    }

    private function directory(): PartnerDirectoryService
    {
        return app(PartnerDirectoryService::class);
    }

    private function service(array $data = [], ?Partner $partner = null): PartnerService
    {
        return $this->directory()->createService($partner ?? $this->partner, $data + [
            'name' => 'Primary health post', 'category' => 'health', 'status' => 'active', 'block_ids' => [$this->hill->id],
        ], $this->coordinator);
    }

    public function test_coordinator_adds_a_partner_and_a_service_covering_blocks(): void
    {
        $this->actingAs($this->coordinator)->post('/partners', ['name' => 'Protection Working Group', 'type' => 'un', 'focal_phone' => '01811100002', 'focal_email' => 'pwg@example.org', 'is_active' => 1])
            ->assertRedirect('/partners/2');
        $partner = Partner::find(2);
        $this->assertSame('PRT-002', $partner->code);

        $this->actingAs($this->coordinator)->post("/partners/{$partner->id}/services", [
            'name' => 'Protection desk', 'category' => 'protection', 'status' => 'active', 'referral_required' => 1, 'daily_capacity' => 20,
            'location' => 'Community centre', 'block_ids' => [$this->hill->id, $this->valley->id],
        ])->assertRedirect('/partners/services/1');

        $service = PartnerService::first();
        $this->assertSame('SVC-00001', $service->code);
        $this->assertSame(ServiceCategory::Protection, $service->category);
        $this->assertTrue($service->referral_required);
        $this->assertEqualsCanonicalizing([$this->hill->id, $this->valley->id], $service->blocks->pluck('id')->all());
        $this->assertSame($this->coordinator->id, $service->updated_by);
    }

    public function test_service_needs_a_name_category_and_at_least_one_block_and_valid_dates(): void
    {
        $this->actingAs($this->coordinator)->from('/partners/1/services/create')->post('/partners/1/services', ['name' => 'X', 'category' => 'spa', 'status' => 'active'])
            ->assertRedirect('/partners/1/services/create')->assertSessionHasErrors(['name', 'category', 'block_ids']);
        $this->actingAs($this->coordinator)->from('/partners/1/services/create')->post('/partners/1/services', [
            'name' => 'Mobile clinic', 'category' => 'health', 'status' => 'active', 'block_ids' => [$this->hill->id], 'valid_from' => '2026-12-10', 'valid_to' => '2026-12-01',
        ])->assertSessionHasErrors('valid_to');
        $this->assertSame(0, PartnerService::count());
    }

    public function test_field_officers_can_read_the_directory_but_not_change_it(): void
    {
        $service = $this->service();
        $this->actingAs($this->field)->get('/partners/services')->assertOk()->assertSee('Primary health post');
        $this->actingAs($this->field)->get("/partners/services/{$service->id}")->assertOk()->assertSee('Camp Health Partners');
        $this->actingAs($this->field)->get('/partners/create')->assertForbidden();
        $this->actingAs($this->field)->post('/partners', ['name' => 'X', 'type' => 'ngo'])->assertForbidden();
        $this->actingAs($this->field)->put("/partners/services/{$service->id}", ['name' => 'Renamed', 'category' => 'health', 'status' => 'active', 'block_ids' => [$this->hill->id]])->assertForbidden();
        $this->actingAs($this->field)->post("/partners/services/{$service->id}/status", ['status' => 'suspended'])->assertForbidden();
    }

    public function test_active_scope_respects_status_validity_dates_and_partner_state(): void
    {
        $active = $this->service(['name' => 'Open clinic']);
        $this->service(['name' => 'Suspended clinic', 'status' => 'suspended']);
        $this->service(['name' => 'Future clinic', 'valid_from' => now()->addDays(3)->toDateString()]);
        $this->service(['name' => 'Ended clinic', 'valid_to' => now()->subDay()->toDateString()]);
        $inactivePartner = $this->directory()->createPartner(['name' => 'Gone NGO', 'type' => 'ngo', 'is_active' => false]);
        $this->service(['name' => 'Orphan clinic'], $inactivePartner);

        $this->assertSame(['Open clinic'], PartnerService::active()->pluck('name')->all());
        $this->assertTrue($active->isActive());
        $this->assertFalse(PartnerService::firstWhere('name', 'Ended clinic')->isActive());

        $this->actingAs($this->field)->get('/partners/services')->assertOk()->assertSee('Open clinic')->assertDontSee('Suspended clinic');
        $this->actingAs($this->field)->get('/partners/services?all=1')->assertOk()->assertSee('Suspended clinic');
    }

    public function test_coverage_map_counts_services_per_block_and_lists_core_gaps(): void
    {
        $this->service(['name' => 'Clinic', 'category' => 'health', 'block_ids' => [$this->hill->id, $this->valley->id]]);
        $this->service(['name' => 'Feeding', 'category' => 'nutrition', 'block_ids' => [$this->hill->id]]);
        $this->service(['name' => 'Protection desk', 'category' => 'protection', 'block_ids' => [$this->hill->id]]);
        $this->service(['name' => 'Water team', 'category' => 'wash', 'block_ids' => [$this->hill->id, $this->valley->id]]);
        $this->service(['name' => 'Counselling', 'category' => 'psychosocial', 'block_ids' => [$this->hill->id]]);
        $this->service(['name' => 'Closed counselling', 'category' => 'psychosocial', 'status' => 'closed', 'block_ids' => [$this->valley->id]]);

        $coverage = $this->directory()->coverage()->keyBy(fn ($row) => $row['block']->code);
        $this->assertSame([], $coverage['B-01']['gaps']);
        $this->assertSame(5, $coverage['B-01']['total']);
        $this->assertEquals([ServiceCategory::Nutrition, ServiceCategory::Protection, ServiceCategory::Psychosocial], $coverage['B-05']['gaps']);
        $this->assertSame(2, $coverage['B-05']['services']['health'] + $coverage['B-05']['services']['wash']);

        $gaps = $this->directory()->gaps();
        $this->assertCount(1, $gaps);
        $this->assertSame('B-05', $gaps[0]['block']->code);

        $this->actingAs($this->field)->get('/partners/services/map')->assertOk()->assertSee('Lower Valley')->assertSee('Protection');
        $this->actingAs($this->field)->get('/dashboard')->assertOk()->assertSee('Service coverage gaps')->assertSee('B-05');
    }

    public function test_directory_filters_by_block_category_and_text(): void
    {
        $this->service(['name' => 'Hillside clinic', 'block_ids' => [$this->hill->id]]);
        $this->service(['name' => 'Valley water team', 'category' => 'wash', 'block_ids' => [$this->valley->id]]);

        $this->actingAs($this->field)->get('/partners/services?block='.$this->valley->id)->assertOk()->assertSee('Valley water team')->assertDontSee('Hillside clinic');
        $this->actingAs($this->field)->get('/partners/services?category=health')->assertOk()->assertSee('Hillside clinic')->assertDontSee('Valley water team');
        $this->actingAs($this->field)->get('/partners/services?q=water')->assertOk()->assertSee('Valley water team')->assertDontSee('Hillside clinic');
        $this->assertCount(1, $this->directory()->reachable($this->valley, ServiceCategory::Wash));
        $this->assertCount(0, $this->directory()->reachable($this->valley, ServiceCategory::Health));
    }

    public function test_updating_a_service_resyncs_its_blocks_and_suspending_hides_it(): void
    {
        $service = $this->service();
        $this->actingAs($this->coordinator)->put("/partners/services/{$service->id}", [
            'name' => 'Primary health post (new site)', 'category' => 'health', 'status' => 'active', 'block_ids' => [$this->valley->id], 'daily_capacity' => 80,
        ])->assertRedirect("/partners/services/{$service->id}");
        $service->refresh();
        $this->assertSame([$this->valley->id], $service->blocks->pluck('id')->all());
        $this->assertSame(80, $service->daily_capacity);

        $this->actingAs($this->coordinator)->post("/partners/services/{$service->id}/status", ['status' => 'suspended'])->assertRedirect();
        $this->assertSame(ServiceStatus::Suspended, $service->fresh()->status);
        $this->assertSame(0, PartnerService::active()->count());
        $this->actingAs($this->field)->get("/partners/services/{$service->id}")->assertOk()->assertSee('not accepting people right now');
    }

    public function test_partner_pages_render(): void
    {
        $this->service();
        $this->actingAs($this->coordinator)->get('/partners')->assertOk()->assertSee('Camp Health Partners')->assertSee('Add partner');
        $this->actingAs($this->coordinator)->get("/partners/{$this->partner->id}")->assertOk()->assertSee('Primary health post')->assertSee('Dr. Farhana');
        $this->actingAs($this->coordinator)->get("/partners/{$this->partner->id}/edit")->assertOk();
        $this->actingAs($this->coordinator)->put("/partners/{$this->partner->id}", ['name' => 'Camp Health Partners Ltd', 'type' => 'private', 'is_active' => 0])->assertRedirect("/partners/{$this->partner->id}");
        $this->assertFalse($this->partner->fresh()->is_active);
        $this->assertSame(0, PartnerService::active()->count()); // inactive partner hides its services
    }
}
