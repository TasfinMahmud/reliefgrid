{{-- Feature 17 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">LPG refills to follow up</span>
        <a href="{{ route('fuel.monitoring') }}" class="small">Monitoring</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Household</th><th>Block</th><th>Status</th><th class="text-end">Days since cylinder</th></tr></thead>
            <tbody>
            @forelse($overdue->concat($dueSoon) as $e)
                <tr class="{{ $e->isOverdue() ? 'table-danger' : '' }}">
                    <td><a href="{{ route('fuel.show', $e) }}">{{ $e->household->code }}</a> <span class="small text-muted">{{ $e->household->head_name }}</span></td>
                    <td>{{ $e->block->code }}</td>
                    <td>@if($e->isOverdue())<span class="badge bg-danger">overdue</span>@else<span class="badge bg-warning text-dark">due {{ $e->nextRefillDue()->format('d M') }}</span>@endif</td>
                    <td class="text-end">{{ $e->daysSinceLastFill() }} / {{ $e->refill_interval_days }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">No refill overdue or due this week.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
