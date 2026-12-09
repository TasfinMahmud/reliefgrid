<?php

namespace App\Http\Controllers;

use App\Enums\ServiceCategory;
use App\Enums\ServiceStatus;
use App\Models\Block;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\Referral;
use App\Services\PartnerDirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Feature 8 – the service directory, the coverage map and service maintenance.
 */
class PartnerServiceController extends Controller
{
    public function __construct(private readonly PartnerDirectoryService $directory) {}

    /** Service directory: who offers what, where. */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', PartnerService::class);
        $services = PartnerService::with(['partner', 'blocks'])
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->when($request->filled('block'), fn ($q) => $q->coveringBlock($request->integer('block')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($request->string('q')).'%'])
                ->orWhereHas('partner', fn ($p) => $p->whereRaw('LOWER(name) LIKE ?', ['%'.strtolower($request->string('q')).'%']))))
            ->when(! $request->boolean('all'), fn ($q) => $q->active())
            ->orderBy('category')->orderBy('name')->get();

        return view('partners.services.index', [
            'services' => $services,
            'categories' => ServiceCategory::options(),
            'blocks' => Block::orderBy('code')->get(),
            'counts' => ['active' => PartnerService::active()->count(), 'partners' => Partner::active()->count(), 'gaps' => $this->directory->gaps()->count()],
        ]);
    }

    /** Coverage map: blocks × categories, with gaps. */
    public function map(): View
    {
        $this->authorize('viewAny', PartnerService::class);

        return view('partners.services.map', ['rows' => $this->directory->coverage(), 'categories' => ServiceCategory::cases()]);
    }

    public function show(PartnerService $service): View
    {
        $this->authorize('view', $service);
        $service->load(['partner', 'blocks', 'updatedBy']);

        return view('partners.services.show', [
            'service' => $service,
            'referrals' => class_exists(Referral::class) ? $service->referrals()->with('household')->latest('referred_at')->limit(10)->get() : collect(),
        ]);
    }

    public function create(Partner $partner): View
    {
        $this->authorize('create', PartnerService::class);

        return view('partners.services.form', $this->formData($partner, new PartnerService(['status' => ServiceStatus::Active, 'category' => ServiceCategory::Health])));
    }

    public function store(Request $request, Partner $partner): RedirectResponse
    {
        $this->authorize('create', PartnerService::class);
        $service = $this->directory->createService($partner, $this->validated($request), $request->user());

        return redirect()->route('partners.services.show', $service)->with('success', "Service {$service->code} added to {$partner->name}.");
    }

    public function edit(PartnerService $service): View
    {
        $this->authorize('update', $service);

        return view('partners.services.form', $this->formData($service->partner, $service));
    }

    public function update(Request $request, PartnerService $service): RedirectResponse
    {
        $this->authorize('update', $service);
        $this->directory->updateService($service, $this->validated($request), $request->user());

        return redirect()->route('partners.services.show', $service)->with('success', 'Service updated.');
    }

    public function status(Request $request, PartnerService $service): RedirectResponse
    {
        $this->authorize('update', $service);
        $data = $request->validate(['status' => ['required', Rule::enum(ServiceStatus::class)]]);
        $this->directory->setStatus($service, ServiceStatus::from($data['status']), $request->user());

        return back()->with('success', "Service marked {$service->status->label()}.");
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'category' => ['required', Rule::enum(ServiceCategory::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:200'],
            'opening_hours' => ['nullable', 'string', 'max:120'],
            'daily_capacity' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'referral_required' => ['nullable', 'boolean'],
            'status' => ['required', Rule::enum(ServiceStatus::class)],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'block_ids' => ['required', 'array', 'min:1'],
            'block_ids.*' => ['integer', 'exists:blocks,id'],
        ], ['block_ids.required' => 'Choose at least one block the service covers.']);
        $data['referral_required'] = $request->boolean('referral_required');

        return $data;
    }

    /** @return array<string,mixed> */
    private function formData(Partner $partner, PartnerService $service): array
    {
        return [
            'partner' => $partner,
            'service' => $service,
            'categories' => ServiceCategory::options(),
            'statuses' => ServiceStatus::cases(),
            'blocks' => Block::orderBy('code')->get(),
            'selectedBlocks' => old('block_ids', $service->exists ? $service->blocks->pluck('id')->all() : []),
        ];
    }
}
