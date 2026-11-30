<?php

namespace App\Http\Controllers;

use App\Models\Block;
use App\Models\DistributionPoint;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    public function store(Request $request): RedirectResponse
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

    public function update(Request $request, DistributionPoint $point): RedirectResponse
    {
        $this->authorize('update', $point);
        $point->update($this->validated($request, $point));

        return redirect()->route('distribution.points.index')->with('success', "Distribution point {$point->code} updated.");
    }

    private function validated(Request $request, ?DistributionPoint $point = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('distribution_points', 'code')->ignore($point?->id)],
            'name' => ['required', 'string', 'max:120'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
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
