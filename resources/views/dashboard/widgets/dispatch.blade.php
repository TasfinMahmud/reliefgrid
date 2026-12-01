{{-- Feature 7 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Active dispatches</span>
        <a href="{{ route('dispatches.index') }}" class="small">All dispatches</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Dispatch</th><th>Date</th><th>To</th><th>Vehicle</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($dispatches as $d)
                <tr>
                    <td><a href="{{ route('dispatches.show', $d) }}">{{ $d->code }}</a></td>
                    <td class="text-nowrap">{{ $d->planned_for->format('d M') }}</td>
                    <td>{{ $d->destinationBlock->code }} · {{ \Illuminate\Support\Str::limit($d->destination_point, 18) }}</td>
                    <td>{{ $d->vehicle?->registration_number ?? '—' }}</td>
                    <td><x-badge :status="$d->status" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No active dispatches.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
