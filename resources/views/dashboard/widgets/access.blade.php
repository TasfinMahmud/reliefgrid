{{-- Feature 19 dashboard panel --}}
<div class="card shadow-sm h-100">
    @if($manager)
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Access patterns to review</span>
            <a href="{{ route('access.index') }}" class="small">Access review</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Flag</th><th>User</th><th>Rule</th><th class="text-end">Records</th><th>When</th></tr></thead>
                <tbody>
                @forelse($flags as $f)
                    <tr>
                        <td><a href="{{ route('access.show', $f) }}">{{ $f->code }}</a></td>
                        <td>{{ $f->user->name }}</td>
                        <td class="small">{{ $f->ruleLabel() }}</td>
                        <td class="text-end">{{ $f->records }}</td>
                        <td class="small text-nowrap">{{ $f->window_start->format('d M H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No access pattern waiting for review.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Your recent record views</span>
            <a href="{{ route('access.mine') }}" class="small">My data access</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>When</th><th>Action</th><th>Record</th></tr></thead>
                <tbody>
                @forelse($mine as $l)
                    <tr><td class="small text-nowrap">{{ $l->accessed_at->format('d M H:i') }}</td><td class="small">{{ $l->action }}</td><td class="small">{{ $l->subject() }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-muted">Every personal record you open is logged here, so you can see your own trail.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
