<x-app-layout title="Duplicate & anomaly review">
    <x-slot name="header">
        <div>
            <h1>Duplicate &amp; anomaly review</h1>
            <div class="text-muted small">Households that look like the same family registered twice, or records with implausible data. A reviewer decides – nothing is deactivated automatically.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('check', \App\Models\ReviewFlag::class)
                <a href="{{ route('review.check') }}" class="btn btn-outline-secondary btn-sm">Check before registering</a>
            @endcan
            @can('scan', \App\Models\ReviewFlag::class)
                <form method="POST" action="{{ route('review.scan') }}">@csrf<button class="btn btn-rg btn-sm" title="Also runs every night">Scan now</button></form>
            @endcan
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><a href="{{ route('review.index', ['status' => 'pending', 'type' => 'duplicate']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Possible duplicates</div><div class="stat-value">{{ $counts['duplicates'] }}</div><div class="small text-muted">waiting for review</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('review.index', ['status' => 'pending', 'type' => 'anomaly']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Anomalies</div><div class="stat-value">{{ $counts['anomalies'] }}</div><div class="small text-muted">waiting for review</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('review.index', ['status' => 'confirmed']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Confirmed</div><div class="stat-value">{{ $counts['confirmed'] }}</div><div class="small text-muted">duplicates removed / records fixed</div></div></div></a></div>
        <div class="col-6 col-lg-3"><a href="{{ route('review.index', ['status' => 'dismissed']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Dismissed</div><div class="stat-value">{{ $counts['dismissed'] }}</div><div class="small text-muted">checked, different families</div></div></div></a></div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <select aria-label="Status" name="status" class="form-select">
                <option value="pending" @selected($status === 'pending')>Needs review</option>
                @foreach($statuses as $s)
                    @if($s->value !== 'pending')<option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>@endif
                @endforeach
                <option value="all" @selected($status === 'all')>All</option>
            </select>
        </div>
        <div class="col-md-3">
            <select aria-label="Type" name="type" class="form-select">
                <option value="">Duplicates and anomalies</option>
                @foreach($types as $t)
                    <option value="{{ $t->value }}" @selected(request('type') === $t->value)>{{ $t->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
        <div class="col-md-4 text-md-end small text-muted align-self-center">Last scan: {{ $lastScan ? \Illuminate\Support\Carbon::parse($lastScan)->format('d M Y H:i') : 'never' }}</div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Type</th><th>Household</th><th>Looks like / finding</th><th>Why</th><th class="text-end">Score</th><th>Status</th><th>Found</th></tr></thead>
                <tbody>
                @forelse($flags as $flag)
                    <tr>
                        <td><x-badge :status="$flag->type" /></td>
                        <td><a href="{{ route('review.show', $flag) }}" class="fw-semibold">{{ $flag->household->code }}</a><div class="small text-muted">{{ $flag->household->head_name }} · {{ $flag->household->block->code }}</div></td>
                        <td>
                            @if($flag->isDuplicate())
                                <span class="fw-semibold">{{ $flag->relatedHousehold->code }}</span><div class="small text-muted">{{ $flag->relatedHousehold->head_name }} · {{ $flag->relatedHousehold->block->code }}</div>
                            @else
                                {{ $flag->signals[0]['signal'] ?? '' }}
                            @endif
                        </td>
                        <td class="small">
                            @foreach($flag->signals as $signal)
                                @if($flag->isDuplicate())
                                    <span class="badge bg-light text-dark border fw-normal">{{ $signal['signal'] }} +{{ $signal['points'] }}</span>
                                @else
                                    {{ $signal['detail'] }}
                                @endif
                            @endforeach
                        </td>
                        <td class="text-end">@if($flag->isDuplicate())<span class="fw-semibold">{{ $flag->score }}</span><div class="small text-muted">{{ $flag->likelihood() }}</div>@else—@endif</td>
                        <td><x-badge :status="$flag->status" /></td>
                        <td class="small text-muted text-nowrap">{{ $flag->detected_at->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No flags. Press "Scan now" to compare every active household.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($flags->hasPages())<div class="card-footer">{{ $flags->links() }}</div>@endif
    </div>
</x-app-layout>
