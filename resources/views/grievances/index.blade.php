<x-app-layout title="Grievances">
    <x-slot name="header">
        <div>
            <h1>Grievances</h1>
            <div class="text-muted small">Every complaint is followed until a response reaches the complainant. Missed deadlines escalate automatically.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('create', \App\Models\Grievance::class)
                <a href="{{ route('grievances.create') }}" class="btn btn-rg btn-sm">Register grievance</a>
            @endcan
            @can('escalate', \App\Models\Grievance::class)
                <form method="POST" action="{{ route('grievances.escalate') }}">@csrf<button class="btn btn-outline-danger btn-sm" title="Also runs automatically every 15 minutes">Run escalation check</button></form>
            @endcan
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        @foreach([['Awaiting response', $counts['awaiting'], []], ['Overdue', $counts['overdue'], ['overdue' => 1]], ['Escalated', $counts['escalated'], ['escalated' => 1]], ['Assigned to me', $counts['mine'], ['mine' => 1]]] as [$label, $value, $query])
            <div class="col-6 col-lg-3">
                <a href="{{ route('grievances.index', $query) }}" class="text-decoration-none text-dark">
                    <div class="card stat-card h-100" @if($label === 'Overdue' && $value) style="--rg-stat: #dc3545" @endif><div class="card-body py-3">
                        <div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div>
                    </div></div>
                </a>
            </div>
        @endforeach
    </div>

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
            <select aria-label="Category" name="category" class="form-select">
                <option value="">Any category</option>
                @foreach($categories as $v => $l)
                    <option value="{{ $v }}" @selected(request('category') === $v)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <select aria-label="Urgency" name="urgency" class="form-select">
                <option value="">Any urgency</option>
                @foreach($urgencies as $u)
                    <option value="{{ $u->value }}" @selected(request('urgency') === $u->value)>{{ $u->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex align-items-center">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="overdue" value="1" id="overdue" @checked(request('overdue'))><label class="form-check-label" for="overdue">Overdue only</label></div>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Case</th><th>Subject</th><th>Category</th><th>Urgency</th><th>Assigned to</th><th>Response due</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($grievances as $g)
                    <tr class="{{ $g->isOverdue() ? 'table-danger' : '' }}">
                        <td><a href="{{ route('grievances.show', $g) }}" class="fw-semibold">{{ $g->code }}</a><div class="small text-muted">{{ $g->received_at->format('d M Y') }} · {{ $g->block?->code ?? '—' }}</div></td>
                        <td>{{ \Illuminate\Support\Str::limit($g->subject, 60) }}</td>
                        <td class="small">{{ $g->category->label() }}@if($g->category->isSensitive()) <span class="badge bg-dark" title="Visible only to the people involved">restricted</span>@endif</td>
                        <td><span class="badge {{ $g->urgency->badgeClass() }}">{{ $g->urgency->label() }}</span></td>
                        <td class="small">{{ $g->assignee?->name ?? '—' }}</td>
                        <td class="small text-nowrap">
                            @if(in_array($g->status->value, \App\Enums\GrievanceStatus::awaitingResponse(), true))
                                <span class="{{ $g->isOverdue() ? 'text-danger fw-semibold' : '' }}">{{ $g->due_at->format('d M H:i') }}</span>
                                <div class="text-muted">{{ $g->isOverdue() ? 'overdue '.$g->due_at->diffForHumans(null, true) : 'in '.$g->due_at->diffForHumans(null, true) }}</div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td><x-badge :status="$g->status" />@if($g->escalation_level)<span class="badge bg-danger ms-1">escalated L{{ $g->escalation_level }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No grievances match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $grievances->links() }}</div>
</x-app-layout>
