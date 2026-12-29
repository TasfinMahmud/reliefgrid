<?php

namespace App\Http\Controllers;

use App\Http\Requests\Partners\PartnerRequest;
use App\Models\Partner;
use App\Services\PartnerDirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Feature 8 – partner organisations.
 */
class PartnerController extends Controller
{
    public function __construct(private readonly PartnerDirectoryService $directory) {}

    public function index(): View
    {
        $this->authorize('viewAny', Partner::class);

        return view('partners.partners.index', [
            'partners' => Partner::withCount(['services', 'activeServices'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Partner::class);

        return view('partners.partners.form', ['partner' => new Partner(['is_active' => true, 'type' => 'ngo']), 'types' => Partner::TYPES]);
    }

    public function store(PartnerRequest $request): RedirectResponse
    {
        $this->authorize('create', Partner::class);
        $partner = $this->directory->createPartner($this->validated($request));

        return redirect()->route('partners.show', $partner)->with('success', "Partner {$partner->name} added. Now add the services it runs.");
    }

    public function show(Partner $partner): View
    {
        $this->authorize('view', $partner);

        return view('partners.partners.show', ['partner' => $partner->load(['services.blocks'])]);
    }

    public function edit(Partner $partner): View
    {
        $this->authorize('update', $partner);

        return view('partners.partners.form', ['partner' => $partner, 'types' => Partner::TYPES]);
    }

    public function update(PartnerRequest $request, Partner $partner): RedirectResponse
    {
        $this->authorize('update', $partner);
        $this->directory->updatePartner($partner, $this->validated($request));

        return redirect()->route('partners.show', $partner)->with('success', 'Partner updated.');
    }

    /** @return array<string,mixed> */
    private function validated(PartnerRequest $request): array
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
