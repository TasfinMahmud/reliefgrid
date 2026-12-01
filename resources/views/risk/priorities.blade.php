<x-app-layout title="Risk priorities">
    <x-slot name="header">
        <div>
            <h1>Priorities from the risk tier</h1>
            <div class="text-muted small">Where to pre-position materials first, and which shelter repairs to do first.</div>
        </div>
        <a href="{{ route('risk.index') }}" class="btn btn-outline-secondary btn-sm">Block risk</a>
    </x-slot>

    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold">Pre-positioning order</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>#</th><th>Block</th><th>Tier</th><th>Main hazard</th><th class="text-end">Households</th><th class="text-end">Free evacuation places</th><th>Pre-position</th><th>Guidance</th></tr></thead>
                <tbody>
                @forelse($blocks as $i => $row)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td><a href="{{ route('risk.blocks.show', $row['block']) }}">{{ $row['block']->code }}</a> {{ $row['block']->name }}</td>
                        <td><x-badge :status="$row['score']->tier" /> <span class="small text-muted">{{ $row['score']->overall_score }}</span></td>
                        <td>{{ ucfirst($row['score']->mainHazard()) }}</td>
                        <td class="text-end">{{ $row['households'] }}</td>
                        <td class="text-end">{{ $row['free_evacuation_places'] ?? '—' }}</td>
                        <td class="small">{{ $row['items']->isNotEmpty() ? $row['items']->implode(', ') : '—' }}</td>
                        <td class="small text-muted">{{ $row['score']->tier->guidance() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No blocks scored yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Shelter repair queue (highest block risk first, then severity)</div>
        @if($repairs === null)
            <div class="card-body text-muted small">The shelter repair module (Feature 12) is not installed.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>#</th><th>Request</th><th>Household</th><th>Block tier</th><th>Severity</th><th>Status</th><th>Raised</th></tr></thead>
                    <tbody>
                    @forelse($repairs as $i => $row)
                        @php($r = $row['request'])
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>@if(Route::has('repairs.show'))<a href="{{ route('repairs.show', $r) }}">{{ $r->code }}</a>@else{{ $r->code }}@endif</td>
                            <td>{{ $r->household?->code }} <span class="small text-muted">{{ $r->block?->code }}</span></td>
                            <td>@if($row['score'])<x-badge :status="$row['score']->tier" />@else<span class="text-muted small">not scored</span>@endif</td>
                            <td>{{ ucfirst($r->severity ?? '—') }}</td>
                            <td><x-badge :status="$r->status" /></td>
                            <td class="small text-nowrap">{{ $r->created_at->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-muted">No open repair requests.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
