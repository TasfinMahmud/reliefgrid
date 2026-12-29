<x-app-layout title="Clean fuel">
    <x-slot name="header">
        <div>
            <h1>Clean fuel (LPG) programme</h1>
            <div class="text-muted small">Households with a stove and cylinder, their refill rhythm and who is overdue – so firewood collection goes down and nobody resells gas.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('fuel.monitoring') }}" class="btn btn-outline-secondary btn-sm">Overdue &amp; early refills</a>
            @can('create', \App\Models\FuelEnrolment::class)
                <a href="{{ route('fuel.create') }}" class="btn btn-rg btn-sm">Enrol a household</a>
            @endcan
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Active enrolments</div><div class="stat-value">{{ $totals['active'] }}</div><div class="small text-muted">of {{ $totals['households'] }} active households ({{ $totals['households'] ? round($totals['active'] / $totals['households'] * 100) : 0 }}%)</div></div></div></div>
        <div class="col-6 col-lg-3"><a href="{{ route('fuel.monitoring') }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Overdue refills</div><div class="stat-value {{ $totals['overdue'] ? 'text-danger' : '' }}">{{ $totals['overdue'] }}</div><div class="small text-muted">past 150% of their interval</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('fuel.monitoring') }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Due this week</div><div class="stat-value">{{ $totals['due'] }}</div><div class="small text-muted">refills to prepare</div></div></div></a></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Cylinder</div><div class="stat-value">{{ config('fuel.cylinder_size_kg') }}<span class="fs-6 text-muted"> kg</span></div><div class="small text-muted">refill every {{ collect(config('fuel.refill_intervals'))->pluck('days')->implode(' / ') }} days by household size</div></div></div></div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-header fw-semibold">Coverage by block</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead class="table-light"><tr><th>Block</th><th class="text-end">Households</th><th class="text-end">Enrolled</th><th class="text-end">Active</th><th style="width: 30%">Coverage</th><th class="text-end">Overdue</th></tr></thead>
                <tbody>
                @foreach($coverage as $row)
                    <tr>
                        <td><a href="{{ route('fuel.index', ['block' => $row['block']->id]) }}" class="fw-semibold">{{ $row['block']->code }}</a> <span class="small text-muted">{{ $row['block']->name }}</span></td>
                        <td class="text-end">{{ $row['households'] }}</td>
                        <td class="text-end">{{ $row['enrolled'] }}</td>
                        <td class="text-end">{{ $row['active'] }}</td>
                        <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar bg-success" style="width: {{ $row['coverage'] }}%"></div></div><span class="small">{{ $row['coverage'] }}%</span></div></td>
                        <td class="text-end {{ $row['overdue'] ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $row['overdue'] ?: '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><input name="q" class="form-control" value="{{ request('q') }}" placeholder="Household code or name"></div>
        <div class="col-md-3"><select aria-label="Block" name="block" class="form-select"><option value="">Any block</option>@foreach($blocks as $b)<option value="{{ $b->id }}" @selected(request('block') == $b->id)>{{ $b->display_name }}</option>@endforeach</select></div>
        <div class="col-md-3"><select aria-label="Status" name="status" class="form-select"><option value="">Any status</option>@foreach($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Enrolment</th><th>Household</th><th>Block</th><th class="text-end">Size</th><th class="text-end">Interval</th><th>Last full cylinder</th><th>Next refill</th><th class="text-end">Refills</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($enrolments as $e)
                    <tr class="{{ $e->isOverdue() ? 'table-danger' : ($e->isDueSoon() ? 'table-warning' : '') }}">
                        <td><a href="{{ route('fuel.show', $e) }}" class="fw-semibold">{{ $e->code }}</a></td>
                        <td>{{ $e->household->code }} <span class="small text-muted">{{ $e->household->head_name }}</span></td>
                        <td>{{ $e->block->code }}</td>
                        <td class="text-end">{{ $e->household->household_size }}</td>
                        <td class="text-end">{{ $e->refill_interval_days }} d</td>
                        <td class="small text-nowrap">{{ $e->lastFillAt()?->format('d M Y') }} <span class="text-muted">({{ $e->daysSinceLastFill() }} d ago)</span></td>
                        <td class="small text-nowrap">{{ $e->isActive() ? $e->nextRefillDue()?->format('d M Y') : '—' }}@if($e->isOverdue()) <span class="badge bg-danger">overdue</span>@elseif($e->isDueSoon()) <span class="badge bg-warning text-dark">due</span>@endif</td>
                        <td class="text-end">{{ $e->refill_count }}@if($e->early_refill_count) <span class="badge bg-warning text-dark" title="early refills">{{ $e->early_refill_count }} early</span>@endif</td>
                        <td><x-badge :status="$e->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No enrolments match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($enrolments->hasPages())<div class="card-footer">{{ $enrolments->links() }}</div>@endif
    </div>
</x-app-layout>
