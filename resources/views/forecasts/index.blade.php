@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
<x-app-layout title="Demand forecasts">
    <x-slot name="header">
        <div>
            <h1>Demand forecast by distribution point</h1>
            <div class="text-muted small">What each point will need, from its handover history, the entitlements still to be collected and active hazard alerts – compared with the stock of its warehouse.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('generate', \App\Models\DemandForecastRun::class)
                <form method="POST" action="{{ route('forecasts.generate') }}" class="d-flex gap-2">
                    @csrf
                    <select aria-label="Forecast horizon" name="horizon_days" class="form-select form-select-sm" style="width: auto">
                        @foreach($horizons as $h)
                            <option value="{{ $h }}" @selected($h === ($run?->horizon_days ?? $defaultHorizon))>Next {{ $h }} days</option>
                        @endforeach
                    </select>
                    <button class="btn btn-rg btn-sm text-nowrap">Generate forecast</button>
                </form>
            @endcan
        </div>
    </x-slot>

    @if(! $run)
        <div class="alert alert-light border">No forecast has been generated yet.
            @can('generate', \App\Models\DemandForecastRun::class) Choose a horizon and press <em>Generate forecast</em>. @endcan
            It also runs automatically every Monday morning.
        </div>
    @else
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Forecast</div><div class="stat-value fs-4">{{ $run->code }}</div><div class="small text-muted">{{ $run->generated_at->format('d M Y H:i') }} · {{ $run->generatedBy?->name ?? 'scheduled' }} · {{ $run->method === 'ml-service' ? 'ML service' : 'local smoothing' }}</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Horizon</div><div class="stat-value">{{ $run->horizon_days }}<span class="fs-6 text-muted"> days</span></div><div class="small text-muted">{{ $run->summary['points'] ?? 0 }} point(s), {{ $run->summary['items'] ?? 0 }} item(s)</div></div></div></div>
            <div class="col-6 col-lg-3"><a href="{{ route('forecasts.index', ['run' => $run->id, 'short' => 1]) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Lines short of stock</div><div class="stat-value {{ $totals['shortfalls'] ? 'text-danger' : '' }}">{{ $totals['shortfalls'] }}</div><div class="small text-muted">of {{ $lines->count() }} point/item lines shown</div></div></div></a></div>
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">To pre-position</div><div class="stat-value">{{ $n($totals['short_qty']) }}</div><div class="small text-muted">units across all short lines</div></div></div></div>
        </div>

        <form method="GET" class="row g-2 mb-3">
            <input type="hidden" name="run" value="{{ $run->id }}">
            <div class="col-md-3">
                <select aria-label="Distribution point" name="point" class="form-select">
                    <option value="">All distribution points</option>
                    @foreach($points as $p)
                        <option value="{{ $p->id }}" @selected(request('point') == $p->id)>{{ $p->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-center">
                <div class="form-check"><input class="form-check-input" type="checkbox" name="short" value="1" id="short" @checked(request('short'))><label class="form-check-label" for="short">Shortfalls only</label></div>
            </div>
            <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
            <div class="col-md-4 text-md-end align-self-center">
                <select aria-label="Forecast run" class="form-select form-select-sm d-inline-block" style="width: auto" onchange="location.href='{{ route('forecasts.index') }}?run='+this.value">
                    @foreach($runs as $r)
                        <option value="{{ $r->id }}" @selected($r->id === $run->id)>{{ $r->code }} · {{ $r->generated_at->format('d M H:i') }} · {{ $r->horizon_days }} d</option>
                    @endforeach
                </select>
            </div>
        </form>

        @forelse($byPoint as $pointId => $pointLines)
            @php($point = $pointLines->first()->point)
            <div class="card shadow-sm mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><a href="{{ route('forecasts.point', ['point' => $point, 'run' => $run->id]) }}" class="fw-semibold">{{ $point->display_name }}</a> <span class="small text-muted">· block {{ $point->block?->code }} · stock from {{ $point->warehouse?->code ?? '—' }}</span></span>
                    @if($pointLines->filter->hasShortfall()->isNotEmpty())<span class="badge bg-danger">{{ $pointLines->filter->hasShortfall()->count() }} short</span>@else<span class="badge bg-success">covered</span>@endif
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Item</th><th class="text-end">History</th><th class="text-end">Planned</th><th class="text-end">Uplift</th><th class="text-end">Needed</th><th class="text-end">In stock</th><th style="width: 18%">Coverage</th><th class="text-end">Shortfall</th><th>Confidence</th></tr></thead>
                        <tbody>
                        @foreach($pointLines as $line)
                            <tr class="{{ $line->hasShortfall() ? 'table-danger' : '' }}">
                                <td>{{ $line->item->name }} <span class="small text-muted">({{ $line->item->unit }})</span></td>
                                <td class="text-end">{{ $n($line->forecast_qty) }}</td>
                                <td class="text-end">{{ $n($line->planned_qty) }}</td>
                                <td class="text-end">{{ (float) $line->uplift_pct > 0 ? '+'.$n($line->uplift_pct).'%' : '—' }}</td>
                                <td class="text-end fw-semibold">{{ $n($line->recommended_qty) }}</td>
                                <td class="text-end">{{ $n($line->stock_available) }}</td>
                                <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar {{ $line->hasShortfall() ? 'bg-danger' : 'bg-success' }}" style="width: {{ $line->coveragePct() }}%"></div></div><span class="small">{{ $line->coveragePct() }}%</span></div></td>
                                <td class="text-end {{ $line->hasShortfall() ? 'fw-semibold text-danger' : 'text-muted' }}">{{ $line->hasShortfall() ? $n($line->shortfall) : '—' }}</td>
                                <td><span class="badge {{ $line->confidenceBadgeClass() }}">{{ $line->confidence }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="card shadow-sm"><div class="card-body text-muted">No lines match this filter.</div></div>
        @endforelse
    @endif
</x-app-layout>
