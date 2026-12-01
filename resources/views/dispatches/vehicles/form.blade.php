<x-app-layout :title="$vehicle->exists ? 'Edit '.$vehicle->registration_number : 'Add vehicle'">
    <x-slot name="header">
        <h1>{{ $vehicle->exists ? 'Edit '.$vehicle->registration_number : 'Add vehicle' }}</h1>
        <a href="{{ route('vehicles.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 720px">
        <form method="POST" action="{{ $vehicle->exists ? route('vehicles.update', $vehicle) : route('vehicles.store') }}" class="card-body">
            @csrf
            @if($vehicle->exists) @method('PUT') @endif
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="registration_number" class="form-label required">Registration number</label>
                    <input id="registration_number" name="registration_number" class="form-control" value="{{ old('registration_number', $vehicle->registration_number) }}" required maxlength="30" placeholder="COX-TA-11-2345">
                </div>
                <div class="col-md-3">
                    <label for="type" class="form-label required">Type</label>
                    <select id="type" name="type" class="form-select" required>
                        @foreach(\App\Models\Vehicle::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', $vehicle->type) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="capacity_kg" class="form-label">Capacity (kg)</label>
                    <input id="capacity_kg" type="number" step="0.01" min="1" name="capacity_kg" class="form-control" value="{{ old('capacity_kg', $vehicle->capacity_kg) }}">
                </div>
                <div class="col-md-6">
                    <label for="driver_name" class="form-label">Driver</label>
                    <input id="driver_name" name="driver_name" class="form-control" value="{{ old('driver_name', $vehicle->driver_name) }}" maxlength="120">
                </div>
                <div class="col-md-6">
                    <label for="driver_phone" class="form-label">Driver phone</label>
                    <input id="driver_phone" name="driver_phone" class="form-control" value="{{ old('driver_phone', $vehicle->driver_phone) }}" maxlength="30">
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes', $vehicle->notes) }}</textarea>
                </div>
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $vehicle->is_active))>
                    <label for="is_active" class="form-check-label">Active (can be assigned to dispatches)</label>
                </div>
            </div>
            <div class="mt-4"><button class="btn btn-rg">Save</button></div>
        </form>
    </div>
</x-app-layout>
