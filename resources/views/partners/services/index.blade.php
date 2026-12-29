<x-app-layout title="Service directory">
    <x-slot name="header">
        <div>
            <h1>Partner service directory</h1>
            <div class="text-muted small">Who offers what, where, and whether a referral is needed. Use it to answer "where can this family get help with…".</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('partners.services.map') }}" class="btn btn-outline-secondary btn-sm">Coverage map</a>
            <a href="{{ route('partners.index') }}" class="btn btn-outline-secondary btn-sm">Partner organisations</a>
            @if(\Illuminate\Support\Facades\Route::has('referrals.create'))
                @can('create', \App\Models\Referral::class)
                    <a href="{{ route('referrals.create') }}" class="btn btn-rg btn-sm">Refer someone</a>
                @endcan
            @endif
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Active services</div><div class="stat-value">{{ $counts['active'] }}</div><div class="small text-muted">accepting people now</div></div></div></div>
        <div class="col-6 col-lg-3"><a href="{{ route('partners.index') }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Partners</div><div class="stat-value">{{ $counts['partners'] }}</div><div class="small text-muted">active organisations</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('partners.services.map') }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Blocks with gaps</div><div class="stat-value {{ $counts['gaps'] ? 'text-danger' : '' }}">{{ $counts['gaps'] }}</div><div class="small text-muted">missing a core service</div></div></div></a></div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><input name="q" class="form-control" value="{{ request('q') }}" placeholder="Service or partner name"></div>
        <div class="col-md-3">
            <select aria-label="Category" name="category" class="form-select">
                <option value="">Any category</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(request('category') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select aria-label="Block" name="block" class="form-select">
                <option value="">Any block</option>
                @foreach($blocks as $b)<option value="{{ $b->id }}" @selected(request('block') == $b->id)>{{ $b->display_name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="all" value="1" id="all" @checked(request('all'))><label class="form-check-label" for="all">Include inactive</label></div></div>
        <div class="col-md-1"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Service</th><th>Category</th><th>Partner</th><th>Blocks covered</th><th>Where / when</th><th class="text-end">Per day</th><th>Referral</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($services as $s)
                    <tr>
                        <td><a href="{{ route('partners.services.show', $s) }}" class="fw-semibold">{{ $s->name }}</a><div class="small text-muted">{{ $s->code }}</div></td>
                        <td><x-badge :status="$s->category" /></td>
                        <td><a href="{{ route('partners.show', $s->partner) }}">{{ $s->partner->name }}</a></td>
                        <td class="small">{{ $s->blocks->pluck('code')->implode(', ') ?: '—' }}</td>
                        <td class="small">{{ $s->location ?? '—' }}@if($s->opening_hours)<div class="text-muted">{{ $s->opening_hours }}</div>@endif</td>
                        <td class="text-end">{{ $s->daily_capacity ?? '—' }}</td>
                        <td class="small">{{ $s->referral_required ? 'Required' : 'Walk-in' }}</td>
                        <td><x-badge :status="$s->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No services match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
