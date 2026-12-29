<x-app-layout title="Referrals">
    <x-slot name="header">
        <div>
            <h1>Referrals</h1>
            <div class="text-muted small">People sent to partner services, followed until the partner replies and the service is delivered. Protection referrals are visible only to management and the person who made them.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('partners.services.index') }}" class="btn btn-outline-secondary btn-sm">Service directory</a>
            @can('create', \App\Models\Referral::class)
                <a href="{{ route('referrals.create') }}" class="btn btn-rg btn-sm">Refer someone</a>
            @endcan
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><a href="{{ route('referrals.index', ['status' => 'pending']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Awaiting reply</div><div class="stat-value">{{ $counts['awaiting'] }}</div><div class="small text-muted">pending or accepted, not yet started</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('referrals.index', ['overdue' => 1]) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Overdue</div><div class="stat-value {{ $counts['overdue'] ? 'text-danger' : '' }}">{{ $counts['overdue'] }}</div><div class="small text-muted">partner reply past its deadline</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('referrals.index', ['status' => 'in_service']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Receiving service</div><div class="stat-value">{{ $counts['in_service'] }}</div><div class="small text-muted">started, not yet completed</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('referrals.index', ['mine' => 1]) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Referred by me</div><div class="stat-value">{{ $counts['mine'] }}</div><div class="small text-muted">still open</div></div></div></a></div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <select aria-label="Status" name="status" class="form-select">
                <option value="">Any status</option>
                @foreach($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select aria-label="Category" name="category" class="form-select">
                <option value="">Any category</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(request('category') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select aria-label="Service" name="service" class="form-select">
                <option value="">Any service</option>
                @foreach($services as $s)<option value="{{ $s->id }}" @selected(request('service') == $s->id)>{{ $s->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex align-items-center gap-3">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="overdue" value="1" id="overdue" @checked(request('overdue'))><label class="form-check-label" for="overdue">Overdue</label></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="mine" value="1" id="mine" @checked(request('mine'))><label class="form-check-label" for="mine">Mine</label></div>
        </div>
        <div class="col-md-1"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Referral</th><th>Person</th><th>Service</th><th>Urgency</th><th>Referred</th><th>Reply due</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($referrals as $r)
                    <tr class="{{ $r->isOverdue() ? 'table-danger' : '' }}">
                        <td><a href="{{ route('referrals.show', $r) }}" class="fw-semibold">{{ $r->code }}</a>@if($r->isConfidential()) <span class="badge bg-dark">confidential</span>@endif</td>
                        <td>{{ $r->person_name }}<div class="small text-muted">{{ $r->household?->code ?? '' }}{{ $r->block ? ' · '.$r->block->code : '' }}</div></td>
                        <td class="small">{{ $r->service->name }}<div class="text-muted">{{ $r->service->partner->name }}</div></td>
                        <td><x-badge :status="$r->urgency" /></td>
                        <td class="small text-nowrap">{{ $r->referred_at->format('d M Y') }}<div class="text-muted">{{ $r->referredBy->name }}</div></td>
                        <td class="small text-nowrap">{{ $r->status->awaitsFeedback() ? $r->feedback_due_at->format('d M Y H:i') : '—' }}@if($r->isOverdue())<div class="text-danger">{{ $r->feedback_due_at->diffForHumans() }}</div>@endif</td>
                        <td><x-badge :status="$r->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No referrals match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($referrals->hasPages())<div class="card-footer">{{ $referrals->links() }}</div>@endif
    </div>
</x-app-layout>
