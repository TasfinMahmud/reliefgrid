<x-app-layout title="Vehicles">
    <x-slot name="header">
        <div>
            <h1>Vehicles</h1>
            <div class="text-muted small">Vehicles that can be assigned to last-mile dispatches.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\Vehicle::class)
                <a href="{{ route('vehicles.create') }}" class="btn btn-rg btn-sm">Add vehicle</a>
            @endcan
            <a href="{{ route('dispatches.index') }}" class="btn btn-outline-secondary btn-sm">Dispatches</a>
        </div>
    </x-slot>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Registration</th><th>Type</th><th class="text-end">Capacity</th><th>Driver</th><th>Now</th><th class="text-end">Dispatches</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($vehicles as $v)
                    @php($current = $v->currentDispatch())
                    <tr>
                        <td class="fw-semibold">{{ $v->registration_number }}</td>
                        <td>{{ $v->typeLabel() }}</td>
                        <td class="text-end">{{ $v->capacity_kg ? rtrim(rtrim(number_format((float) $v->capacity_kg, 2), '0'), '.').' kg' : '—' }}</td>
                        <td>{{ $v->driver_name ?? '—' }} @if($v->driver_phone)<div class="small text-muted">{{ $v->driver_phone }}</div>@endif</td>
                        <td>@if($current)<a href="{{ route('dispatches.show', $current) }}">{{ $current->code }}</a> <x-badge :status="$current->status" />@else<span class="text-muted small">available</span>@endif</td>
                        <td class="text-end">{{ $v->dispatches_count }}</td>
                        <td>@if($v->is_active)<span class="badge bg-success">Active</span>@else<span class="badge bg-secondary">Inactive</span>@endif</td>
                        <td class="text-end">
                            @can('update', $v)
                                <a href="{{ route('vehicles.edit', $v) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No vehicles registered.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
