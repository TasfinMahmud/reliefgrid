<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dispatch\VehicleRequest;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Feature 7 – vehicle register.
 */
class VehicleController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Vehicle::class);

        $vehicles = Vehicle::withCount('dispatches')->orderByDesc('is_active')->orderBy('registration_number')->get();

        return view('dispatches.vehicles.index', ['vehicles' => $vehicles]);
    }

    public function create(): View
    {
        $this->authorize('create', Vehicle::class);

        return view('dispatches.vehicles.form', ['vehicle' => new Vehicle(['is_active' => true, 'type' => 'truck'])]);
    }

    public function store(VehicleRequest $request): RedirectResponse
    {
        $this->authorize('create', Vehicle::class);
        $vehicle = Vehicle::create($this->validated($request));

        return redirect()->route('vehicles.index')->with('success', "Vehicle {$vehicle->registration_number} added.");
    }

    public function edit(Vehicle $vehicle): View
    {
        $this->authorize('update', $vehicle);

        return view('dispatches.vehicles.form', ['vehicle' => $vehicle]);
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $this->authorize('update', $vehicle);
        $vehicle->update($this->validated($request, $vehicle));

        return redirect()->route('vehicles.index')->with('success', "Vehicle {$vehicle->registration_number} updated.");
    }

    private function validated(VehicleRequest $request, ?Vehicle $vehicle = null): array
    {
        $data = $request->validated();
        $data['registration_number'] = strtoupper(trim($data['registration_number']));
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
