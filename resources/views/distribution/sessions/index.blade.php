<x-app-layout title="Distribution sessions">
    <x-slot name="header">
        <div>
            <h1>Distribution sessions</h1>
            <div class="text-muted small">Scan tokens, verify entitlements and record every handover – online or offline.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\DistributionSession::class)
                <a href="{{ route('distribution.sessions.create') }}" class="btn btn-rg btn-sm">Open session</a>
            @endcan
            <a href="{{ route('distribution.points.index') }}" class="btn btn-outline-secondary btn-sm">Distribution points</a>
        </div>
    </x-slot>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <select aria-label="Status" name="status" class="form-select">
                <option value="">Any status</option>
                @foreach($statuses as $s)
                    <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <select aria-label="Distribution point" name="point_id" class="form-select">
                <option value="">All points</option>
                @foreach($points as $p)
                    <option value="{{ $p->id }}" @selected(request('point_id') == $p->id)>{{ $p->display_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Session</th><th>Date</th><th>Point</th><th>Cycle</th><th>Stock from</th><th class="text-end">Handovers</th><th class="text-end">Exceptions</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($sessions as $s)
                    <tr>
                        <td><a href="{{ route('distribution.sessions.show', $s) }}" class="fw-semibold">{{ $s->code }}</a></td>
                        <td class="text-nowrap">{{ $s->session_date->format('d M Y') }}</td>
                        <td>{{ $s->point->display_name }}</td>
                        <td>{{ $s->cycle->name }}</td>
                        <td>{{ $s->warehouse->code }}</td>
                        <td class="text-end">{{ $s->issuances_count }}</td>
                        <td class="text-end">{{ $s->exceptions_count }}</td>
                        <td><x-badge :status="$s->status" /></td>
                        <td class="text-end">
                            @if($s->isOpen())
                                <a href="{{ route('distribution.sessions.counter', $s) }}" class="btn btn-rg btn-sm">Counter</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No sessions yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $sessions->links() }}</div>
</x-app-layout>
