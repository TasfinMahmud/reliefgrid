<x-app-layout title="Dispatches">
    <x-slot name="header">
        <div>
            <h1>Last-mile dispatches</h1>
            <div class="text-muted small">From the warehouse to the distribution point, confirmed on arrival.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\Dispatch::class)
                <a href="{{ route('dispatches.create') }}" class="btn btn-rg btn-sm">Plan dispatch</a>
            @endcan
            <a href="{{ route('dispatches.discrepancies') }}" class="btn btn-outline-secondary btn-sm">Discrepancies</a>
            <a href="{{ route('vehicles.index') }}" class="btn btn-outline-secondary btn-sm">Vehicles</a>
        </div>
    </x-slot>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <select aria-label="Status" name="status" class="form-select">
                <option value="">Any status</option>
                @foreach($statuses as $s)
                    <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select aria-label="Warehouse" name="warehouse_id" class="form-select">
                <option value="">All warehouses</option>
                @foreach($warehouses as $w)
                    <option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->code }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Dispatch</th><th>Planned for</th><th>From</th><th>To</th><th>Vehicle</th><th class="text-end">Lines</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($dispatches as $d)
                    <tr>
                        <td><a href="{{ route('dispatches.show', $d) }}" class="fw-semibold">{{ $d->code }}</a></td>
                        <td class="text-nowrap">{{ $d->planned_for->format('d M Y') }}</td>
                        <td>{{ $d->warehouse->code }}</td>
                        <td>{{ $d->destinationBlock->code }} · {{ $d->destination_point }}</td>
                        <td>{{ $d->vehicle?->registration_number ?? '—' }}</td>
                        <td class="text-end">{{ $d->lines_count }}</td>
                        <td>
                            <x-badge :status="$d->status" />
                            @if($d->discrepancies_count)<span class="badge bg-danger" title="Delivery discrepancies">{{ $d->discrepancies_count }} discrepanc{{ $d->discrepancies_count === 1 ? 'y' : 'ies' }}</span>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No dispatches yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $dispatches->links() }}</div>
</x-app-layout>
