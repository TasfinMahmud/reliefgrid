{{-- Feature 9 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Referrals awaiting the partner's reply</span>
        <a href="{{ route('referrals.index') }}" class="small">All referrals</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Referral</th><th>Person</th><th>Service</th><th>Reply due</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($referrals as $r)
                <tr class="{{ $r->isOverdue() ? 'table-danger' : '' }}">
                    <td><a href="{{ route('referrals.show', $r) }}">{{ $r->code }}</a></td>
                    <td>{{ $r->person_name }}</td>
                    <td class="small">{{ $r->service->name }}</td>
                    <td class="small text-nowrap">{{ $r->feedback_due_at->format('d M H:i') }}@if($r->isOverdue()) <span class="badge bg-danger">overdue</span>@endif</td>
                    <td><x-badge :status="$r->status" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No referrals waiting.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
