{{-- Feature 3 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Distribution sessions</span>
        <a href="{{ route('distribution.sessions.index') }}" class="small">All sessions</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Session</th><th>Date</th><th>Point</th><th class="text-end">Handovers</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($sessions as $s)
                <tr>
                    <td><a href="{{ route($s->isOpen() ? 'distribution.sessions.counter' : 'distribution.sessions.show', $s) }}">{{ $s->code }}</a></td>
                    <td class="text-nowrap">{{ $s->session_date->format('d M') }}</td>
                    <td>{{ $s->point->code }}</td>
                    <td class="text-end">{{ $s->issuances_count }}</td>
                    <td><x-badge :status="$s->status" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No distribution sessions yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
