<?php

namespace App\Http\Controllers;

use App\Http\Requests\Distribution\DistributionPointRequest;
use App\Models\Block;
use App\Models\DistributionPoint;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Feature 3 – distribution points (where households collect).
 */
class DistributionPointController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', DistributionPoint::class);

        return view('distribution.points.index', [
            'points' => DistributionPoint::with(['block', 'warehouse'])->withCount('sessions')->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', DistributionPoint::class);

        return view('distribution.points.form', ['point' => new DistributionPoint(['is_active' => true])] + $this->options());
    }

    public function store(DistributionPointRequest $request): RedirectResponse
    {
        $this->authorize('create', DistributionPoint::class);
        $point = DistributionPoint::create($this->validated($request));

        return redirect()->route('distribution.points.index')->with('success', "Distribution point {$point->code} created.");
    }

    public function edit(DistributionPoint $point): View
    {
        $this->authorize('update', $point);

        return view('distribution.points.form', ['point' => $point] + $this->options());
    }

    public function update(DistributionPointRequest $request, DistributionPoint $point): RedirectResponse
    {
        $this->authorize('update', $point);
        $point->update($this->validated($request, $point));

        return redirect()->route('distribution.points.index')->with('success', "Distribution point {$point->code} updated.");
    }

    private function validated(DistributionPointRequest $request, ?DistributionPoint $point = null): array
    {
        $data = $request->validated();
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function options(): array
    {
        return [
            'blocks' => Block::orderBy('code')->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(),
        ];
    }
}
