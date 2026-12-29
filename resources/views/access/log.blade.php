<x-app-layout title="Access log">
    <x-slot name="header">
        <div>
            <h1>Access log</h1>
            <div class="text-muted small">Every time a personal record was opened: who, which record (by code), when. Kept {{ config('access.retention_days') }} days.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('access.index') }}" class="btn btn-outline-secondary btn-sm">Access review</a>
            @can('export', \App\Models\DataAccessFlag::class)
                <a href="{{ route('access.log.export', $filters) }}" class="btn btn-rg btn-sm" title="The export is logged and flagged for review">Export CSV</a>
            @endcan
        </div>
    </x-slot>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><select aria-label="User" name="user" class="form-select"><option value="">Any user</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><select aria-label="Type" name="type" class="form-select"><option value="">Any record type</option>@foreach($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach</select></div>
        <div class="col-md-2"><input name="q" class="form-control" value="{{ request('q') }}" placeholder="Record code"></div>
        <div class="col-md-2"><input type="date" name="from" aria-label="From date" class="form-control" value="{{ request('from') }}"></div>
        <div class="col-md-2"><input type="date" name="to" aria-label="To date" class="form-control" value="{{ request('to') }}"></div>
        <div class="col-md-1 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="sensitive" value="1" id="sensitive" @checked(request('sensitive'))><label class="form-check-label small" for="sensitive">Sensitive</label></div></div>
        <div class="col-12"><button class="btn btn-outline-secondary btn-sm">Filter</button> <a href="{{ route('access.log') }}" class="btn btn-link btn-sm">Clear</a></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead class="table-light"><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>IP</th></tr></thead>
                <tbody>
                @forelse($logs as $l)
                    <tr class="{{ $l->export ? 'table-warning' : '' }}">
                        <td class="small text-nowrap">{{ $l->accessed_at->format('d M Y H:i:s') }}</td>
                        <td>{{ $l->user->name }} <span class="small text-muted">{{ $l->user->roleLabel() }}</span></td>
                        <td>{{ $l->action }}@if($l->sensitive) <span class="badge bg-danger-subtle text-danger border border-danger-subtle">sensitive</span>@endif</td>
                        <td>@if($l->subjectUrl())<a href="{{ $l->subjectUrl() }}">{{ $l->subject() }}</a>@else{{ $l->subject() }}@endif</td>
                        <td class="small text-muted">{{ $l->ip }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No log rows match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
    </div>
</x-app-layout>
