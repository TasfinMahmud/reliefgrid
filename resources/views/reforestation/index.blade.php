<x-app-layout title="Reforestation">
    <x-slot name="header">
        <div>
            <h1>Reforestation tracking</h1>
            <div class="text-muted small">Plots planted on slopes, woodlots and home gardens, how many seedlings survive, and which plots need replanting.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('create', \App\Models\ReforestationPlot::class)
                <a href="{{ route('reforestation.create') }}" class="btn btn-rg btn-sm">Register a plot</a>
            @endcan
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Plots</div><div class="stat-value">{{ $totals['open'] }}</div><div class="small text-muted">{{ number_format($totals['area_ha'], 2) }} ha · {{ $totals['established'] }} established</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Seedlings planted</div><div class="stat-value">{{ number_format($totals['planted']) }}</div><div class="small text-muted">{{ number_format($totals['alive']) }} estimated alive</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Survival</div><div class="stat-value {{ $totals['survival'] !== null && $totals['survival'] < config('reforestation.survival_threshold_pct') ? 'text-danger' : '' }}">{{ $totals['survival'] !== null ? $totals['survival'].'%' : '—' }}</div><div class="small text-muted">weighted by seedlings, latest survey per plot</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Need replanting</div><div class="stat-value {{ $totals['replant'] ? 'text-danger' : '' }}">{{ $totals['replant'] }}</div><div class="small text-muted">survival below {{ config('reforestation.survival_threshold_pct') }}%</div></div></div></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">By block</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Block</th><th class="text-end">Plots</th><th class="text-end">Hectares</th><th class="text-end">Planted</th><th class="text-end">Alive</th><th style="width: 22%">Survival</th><th class="text-end">Replant</th><th>Vegetation (risk profile)</th></tr></thead>
                        <tbody>
                        @forelse($byBlock as $row)
                            <tr>
                                <td><a href="{{ route('reforestation.index', ['block' => $row['block']->id]) }}" class="fw-semibold">{{ $row['block']->code }}</a> <span class="small text-muted">{{ $row['block']->name }}</span></td>
                                <td class="text-end">{{ $row['open'] }}@if($row['slope']) <span class="small text-muted">({{ $row['slope'] }} slope)</span>@endif</td>
                                <td class="text-end">{{ $row['area_ha'] }}</td>
                                <td class="text-end">{{ number_format($row['planted']) }}</td>
                                <td class="text-end">{{ number_format($row['alive']) }}</td>
                                <td>@if($row['survival'] !== null)<div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar {{ $row['survival'] < config('reforestation.survival_threshold_pct') ? 'bg-danger' : 'bg-success' }}" style="width: {{ $row['survival'] }}%"></div></div><span class="small">{{ $row['survival'] }}%</span></div>@else<span class="text-muted small">no survey</span>@endif</td>
                                <td class="text-end {{ $row['replant'] ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $row['replant'] ?: '—' }}</td>
                                <td class="small">{{ $row['vegetation'] ? (\App\Models\BlockRiskProfile::VEGETATION[$row['vegetation']] ?? $row['vegetation']) : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-muted">No plots registered yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold">Species planted</div>
                <ul class="list-group list-group-flush">
                    @forelse($species as $s)
                        <li class="list-group-item d-flex justify-content-between small"><span>{{ $s->species }}</span><span class="text-muted">{{ number_format($s->seedlings) }} · {{ $s->plantings }} planting(s)</span></li>
                    @empty
                        <li class="list-group-item text-muted small">Nothing planted yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    @if($attention->isNotEmpty())
        <div class="alert alert-warning py-2 small">
            <strong>{{ $attention->count() }} plot(s) need a visit:</strong>
            @foreach($attention as $p)
                <a href="{{ route('reforestation.show', $p) }}" class="alert-link">{{ $p->code }}</a> ({{ $p->needsReplanting() ? 'survival '.$p->survivalPct().'%' : 'survey overdue' }})@if(! $loop->last), @endif
            @endforeach
        </div>
    @endif

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><select aria-label="Block" name="block" class="form-select"><option value="">Any block</option>@foreach($blocks as $b)<option value="{{ $b->id }}" @selected(request('block') == $b->id)>{{ $b->display_name }}</option>@endforeach</select></div>
        <div class="col-md-3"><select aria-label="Status" name="status" class="form-select"><option value="">Any status</option>@foreach($statuses as $s)<option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="col-md-3"><select aria-label="Purpose" name="purpose" class="form-select"><option value="">Any purpose</option>@foreach($purposes as $k => $label)<option value="{{ $k }}" @selected(request('purpose') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Plot</th><th>Block</th><th>Purpose</th><th class="text-end">Area</th><th class="text-end">Planted</th><th class="text-end">Target</th><th class="text-end">Survival</th><th>Last survey</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($plots as $p)
                    @php($survey = $p->latestSurvey())
                    <tr class="{{ $p->needsReplanting() ? 'table-danger' : ($p->surveyOverdue() ? 'table-warning' : '') }}">
                        <td><a href="{{ route('reforestation.show', $p) }}" class="fw-semibold">{{ $p->code }}</a> <span class="small text-muted">{{ $p->name }}</span></td>
                        <td>{{ $p->block->code }}</td>
                        <td class="small">{{ $p->purposeLabel() }}</td>
                        <td class="text-end">{{ $p->area_ha }} ha</td>
                        <td class="text-end">{{ number_format($p->seedlingsPlanted()) }}</td>
                        <td class="text-end small">{{ $p->target_seedlings ? number_format($p->target_seedlings).' ('.$p->targetProgressPct().'%)' : '—' }}</td>
                        <td class="text-end">{{ $survey ? $survey->survival_pct.'%' : '—' }}@if($p->needsReplanting()) <span class="badge bg-danger">replant</span>@endif</td>
                        <td class="small text-nowrap">{{ $survey?->surveyed_on->format('d M Y') ?? '—' }}@if($p->surveyOverdue()) <span class="badge bg-warning text-dark">overdue</span>@endif</td>
                        <td><x-badge :status="$p->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No plots match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
