{{-- Feature 11 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">{{ $mine ? 'My grievance cases' : 'Grievances closest to their deadline' }}</span>
        <a href="{{ route('grievances.index', $mine ? ['mine' => 1] : []) }}" class="small">All grievances</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Case</th><th>Subject</th><th>Officer</th><th>Due</th></tr></thead>
            <tbody>
            @forelse($cases as $g)
                <tr class="{{ $g->isOverdue() ? 'table-danger' : '' }}">
                    <td><a href="{{ route('grievances.show', $g) }}">{{ $g->code }}</a> <span class="badge {{ $g->urgency->badgeClass() }}">{{ $g->urgency->label() }}</span></td>
                    <td>{{ \Illuminate\Support\Str::limit($g->subject, 32) }}</td>
                    <td class="small">{{ $g->assignee?->name ?? '—' }}</td>
                    <td class="small text-nowrap">{{ $g->due_at->format('d M H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">Nothing waiting for a response.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
