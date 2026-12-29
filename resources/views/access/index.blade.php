<x-app-layout title="Access review">
    <x-slot name="header">
        <div>
            <h1>Data-access review</h1>
            <div class="text-muted small">Who opens personal records, and the patterns that need a second look: bulk browsing, off-hours access, many sensitive cases, exports.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('access.log') }}" class="btn btn-outline-secondary btn-sm">Access log</a>
            <x-confirm-form :action="route('access.run')" confirm="Run the review rules over the last days now?"><button class="btn btn-rg btn-sm">Run review now</button></x-confirm-form>
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Open flags</div><div class="stat-value {{ $summary['open_flags'] ? 'text-warning' : '' }}">{{ $summary['open_flags'] }}</div><div class="small text-muted">waiting for a decision</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Record views today</div><div class="stat-value">{{ $summary['today'] }}</div><div class="small text-muted">by {{ $summary['users_today'] }} user(s) · {{ $summary['week'] }} this week</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Sensitive views today</div><div class="stat-value">{{ $summary['sensitive_today'] }}</div><div class="small text-muted">grievances, complaints, referrals</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Rules</div><div class="stat-value fs-5">{{ count($rules) }}</div><div class="small text-muted">{{ collect($rules)->pluck('label')->implode(' · ') }}</div></div></div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <span class="fw-semibold">Flags</span>
                    <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filter the flags by status">
                        @foreach(['open' => 'Open', 'justified' => 'Justified', 'escalated' => 'Escalated', 'dismissed' => 'Dismissed', 'all' => 'All'] as $k => $label)
                            <a href="{{ route('access.index', ['status' => $k]) }}" class="btn {{ $status === $k ? 'btn-secondary' : 'btn-outline-secondary' }}">{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0 align-middle">
                        <thead class="table-light"><tr><th>Flag</th><th>User</th><th>Rule</th><th>Window</th><th class="text-end">Records</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($flags as $f)
                            <tr>
                                <td><a href="{{ route('access.show', $f) }}" class="fw-semibold">{{ $f->code }}</a></td>
                                <td>{{ $f->user->name }} <span class="small text-muted">{{ $f->user->roleLabel() }}</span></td>
                                <td>{{ $f->ruleLabel() }}<div class="small text-muted">{{ $f->ruleDescription() }}</div></td>
                                <td class="small text-nowrap">{{ $f->window_start->format('d M Y H:i') }} – {{ $f->window_end->format($f->window_end->isSameDay($f->window_start) ? 'H:i' : 'd M H:i') }}</td>
                                <td class="text-end">{{ $f->records }}</td>
                                <td><x-badge :status="$f->status" />@if($f->reviewedBy)<div class="small text-muted">{{ $f->reviewedBy->name }}</div>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">No {{ $status === 'all' ? '' : $status }} flags.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($flags->hasPages())<div class="card-footer">{{ $flags->links() }}</div>@endif
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">Last 7 days by user</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>User</th><th class="text-end">Views</th><th class="text-end">Records</th><th class="text-end">Sensitive</th><th class="text-end">Night</th></tr></thead>
                        <tbody>
                        @forelse($byUser as $row)
                            <tr class="{{ $row['flags'] ? 'table-warning' : '' }}">
                                <td><a href="{{ route('access.log', ['user' => $row['user']?->id]) }}">{{ $row['user']?->name ?? 'Removed user' }}</a><div class="small text-muted">{{ $row['user']?->roleLabel() }}@if($row['flags']) · {{ $row['flags'] }} open flag(s)@endif</div></td>
                                <td class="text-end">{{ $row['total'] }}</td>
                                <td class="text-end">{{ $row['records'] }}</td>
                                <td class="text-end">{{ $row['sensitive'] }}</td>
                                <td class="text-end">{{ $row['off_hours'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">No personal record opened this week.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
