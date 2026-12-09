<?php

namespace App\Services;

use App\Enums\ServiceCategory;
use App\Enums\ServiceStatus;
use App\Models\Block;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 8 – Partner service mapping.
 *
 * Keeps the directory of partner organisations and the services they run, which blocks
 * each service covers, and derives the coverage map: for every block, which service
 * categories are reachable and which core categories are missing (gaps).
 */
class PartnerDirectoryService
{
    // ------------------------------------------------------------------
    // Partners
    // ------------------------------------------------------------------

    /** @param array<string,mixed> $data */
    public function createPartner(array $data): Partner
    {
        return Partner::create($data + ['code' => Partner::nextCode(), 'is_active' => $data['is_active'] ?? true]);
    }

    /** @param array<string,mixed> $data */
    public function updatePartner(Partner $partner, array $data): Partner
    {
        $partner->fill($data)->save();

        return $partner;
    }

    // ------------------------------------------------------------------
    // Services
    // ------------------------------------------------------------------

    /** @param array<string,mixed> $data  includes block_ids */
    public function createService(Partner $partner, array $data, User $actor): PartnerService
    {
        $this->assertDates($data);

        return DB::transaction(function () use ($partner, $data, $actor) {
            $service = PartnerService::create(collect($data)->except('block_ids')->all() + [
                'code' => PartnerService::nextCode(), 'partner_id' => $partner->id, 'status' => $data['status'] ?? ServiceStatus::Active, 'updated_by' => $actor->id,
            ]);
            $service->blocks()->sync($data['block_ids'] ?? []);

            return $service;
        });
    }

    /** @param array<string,mixed> $data */
    public function updateService(PartnerService $service, array $data, User $actor): PartnerService
    {
        $this->assertDates($data);

        return DB::transaction(function () use ($service, $data, $actor) {
            $service->fill(collect($data)->except('block_ids')->all() + ['updated_by' => $actor->id])->save();
            if (array_key_exists('block_ids', $data)) {
                $service->blocks()->sync($data['block_ids'] ?? []);
            }

            return $service;
        });
    }

    public function setStatus(PartnerService $service, ServiceStatus $status, User $actor): PartnerService
    {
        $service->fill(['status' => $status, 'updated_by' => $actor->id])->save();

        return $service;
    }

    private function assertDates(array $data): void
    {
        if (! empty($data['valid_from']) && ! empty($data['valid_to']) && $data['valid_to'] < $data['valid_from']) {
            throw ValidationException::withMessages(['valid_to' => 'The end of validity must be on or after its start.']);
        }
    }

    // ------------------------------------------------------------------
    // Coverage map
    // ------------------------------------------------------------------

    /**
     * For every block: the number of active services per category and the missing core categories.
     *
     * @return Collection<int, array{block: Block, services: array<string,int>, gaps: ServiceCategory[], total: int}>
     */
    public function coverage(): Collection
    {
        $services = PartnerService::active()->with('blocks')->get();

        return Block::orderBy('code')->get()->map(function (Block $block) use ($services) {
            $here = $services->filter(fn (PartnerService $s) => $s->blocks->contains('id', $block->id));
            $counts = [];
            foreach (ServiceCategory::cases() as $category) {
                $counts[$category->value] = $here->where('category', $category)->count();
            }
            $gaps = array_values(array_filter(ServiceCategory::core(), fn (ServiceCategory $c) => $counts[$c->value] === 0));

            return ['block' => $block, 'services' => $counts, 'gaps' => $gaps, 'total' => $here->count()];
        });
    }

    /** Blocks missing at least one core category, worst first. */
    public function gaps(): Collection
    {
        return $this->coverage()->filter(fn ($row) => $row['gaps'] !== [])->sortByDesc(fn ($row) => count($row['gaps']))->values();
    }

    /**
     * Active services that can take someone from a block, optionally in one category.
     *
     * @return Collection<int, PartnerService>
     */
    public function reachable(Block|int|null $block, ?ServiceCategory $category = null): Collection
    {
        return PartnerService::active()->with(['partner', 'blocks'])
            ->when($block, fn ($q) => $q->coveringBlock($block))
            ->when($category, fn ($q) => $q->where('category', $category->value))
            ->orderBy('category')->orderBy('name')->get();
    }
}
