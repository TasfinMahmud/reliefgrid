<x-app-layout title="Block risk">
    <x-slot name="header">
        <div>
            <h1>Flood and landslide risk by block</h1>
            <div class="text-muted small">Scores from rainfall, terrain and incident history. Every score shows the drivers behind it.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('record', \App\Models\BlockRiskScore::class)
                <a href="{{ route('risk.rainfall') }}" class="btn btn-rg btn-sm">Record rainfall</a>
            @endcan
            <a href="{{ route('risk.priorities') }}" class="btn btn-outline-secondary btn-sm">Priorities</a>
            @can('recompute', \App\Models\BlockRiskScore::class)
                <form method="POST" action="{{ route('risk.recompute') }}">@csrf<button class="btn btn-outline-secondary btn-sm">Recompute all</button></form>
            @endcan
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        @foreach(array_reverse($tiers) as $tier)
            <div class="col-6 col-lg-3">
                <a href="{{ route('risk.index', ['tier' => $tier->value]) }}" class="text-decoration-none text-dark">
                    <div class="card stat-card h-100"><div class="card-body py-3">
                        <div class="stat-label"><span class="badge {{ $tier->badgeClass() }}">{{ $tier->label() }}</span></div>
                        <div class="stat-value">{{ $counts[$tier->value] ?? 0 }}</div>
                        <div class="small text-muted">blocks</div>
                    </div></div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Block</th><th>Tier</th><th style="width: 16%">Landslide</th><th style="width: 16%">Flood</th><th>Biggest driver</th><th class="text-end">Rain</th><th>Scored</th></tr></thead>
                <tbody>
                @forelse($scores as $s)
                    @php($top = $s->topDriver())
                    <tr>
                        <td><a href="{{ route('risk.blocks.show', $s->block) }}" class="fw-semibold">{{ $s->block->code }}</a> <span class="small">{{ $s->block->name }}</span></td>
                        <td><x-badge :status="$s->tier" /></td>
                        <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar bg-danger" style="width: {{ (float) $s->landslide_score }}%"></div></div><span class="small">{{ $s->landslide_score }}</span></div></td>
                        <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar bg-primary" style="width: {{ (float) $s->flood_score }}%"></div></div><span class="small">{{ $s->flood_score }}</span></div></td>
                        <td class="small">@if($top){{ $top['factor'] }} ({{ $top['hazard'] }}): {{ $top['value'] }} <span class="text-muted">+{{ $top['points'] }}</span>@endif</td>
                        <td class="text-end small text-nowrap">{{ $s->inputs['rain_mm'] ?? 0 }} mm</td>
                        <td class="small text-muted text-nowrap">{{ $s->computed_at->format('d M H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No scores yet. Record rainfall or press "Recompute all".</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($unscored->isNotEmpty() && ! request('tier'))
        <p class="small text-muted mt-2">Not scored yet: @foreach($unscored as $b)<a href="{{ route('risk.blocks.show', $b) }}">{{ $b->code }}</a>@if(! $loop->last), @endif @endforeach</p>
    @endif
</x-app-layout>
