@php($n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'))
<x-app-layout :title="'Forecast · '.$point->code">
    <x-slot name="header">
        <div>
            <h1>{{ $point->display_name }}</h1>
            <div class="text-muted small">Block {{ $point->block?->display_name }} · stock from {{ $point->warehouse?->code ?? 'no warehouse' }} · {{ $households }} household(s) served here
                @if($run) · forecast {{ $run->code }} for the next {{ $run->horizon_days }} days ({{ $run->generated_at->format('d M Y H:i') }})@endif</div>
        </div>
        <a href="{{ route('forecasts.index', $run ? ['run' => $run->id] : []) }}" class="btn btn-outline-secondary btn-sm">All points</a>
    </x-slot>

    @if($uplift['alert'])
        <div class="alert alert-warning"><strong>{{ $uplift['alert']->severity->label() }} alert active in this block:</strong> {{ $uplift['alert']->title }} – demand is raised by {{ $n($uplift['pct']) }}% while it lasts.</div>
    @endif

    @if($lines->isEmpty())
        <div class="alert alert-light border">No forecast lines for this point in {{ $run?->code ?? 'any run' }}: it has no handover history and no planned entitlements.</div>
    @endif

    @foreach($lines as $line)
        @php($max = max(1, collect($line->history)->max('qty')))
        <div class="card shadow-sm mb-3 {{ $line->hasShortfall() ? 'border-danger' : '' }}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span class="fw-semibold">{{ $line->item->name }} <span class="small text-muted fw-normal">({{ $line->item->unit }})</span></span>
                <span>
                    <span class="badge {{ $line->confidenceBadgeClass() }}">{{ $line->confidence }} confidence</span>
                    @if($line->hasShortfall())<span class="badge bg-danger">short by {{ $n($line->shortfall) }}</span>@else<span class="badge bg-success">covered</span>@endif
                </span>
            </div>
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="small text-muted mb-1">Weekly handovers, last {{ count($line->history) }} weeks</div>
                        <div class="d-flex align-items-end gap-1" style="height: 110px">
                            @foreach($line->history as $week)
                                <div class="flex-fill text-center" title="week of {{ $week['week'] }}: {{ $n($week['qty']) }}">
                                    <div class="bg-primary rounded-top mx-auto" style="height: {{ max(2, round($week['qty'] / $max * 90)) }}px; width: 70%"></div>
                                    <div class="text-muted" style="font-size: .65rem">{{ \Illuminate\Support\Carbon::parse($week['week'])->format('d M') }}</div>
                                </div>
                            @endforeach
                            <div class="flex-fill text-center" title="forecast per week">
                                <div class="bg-warning rounded-top mx-auto border border-dark" style="height: {{ max(2, round(min($max, (float) $line->weekly_rate) / $max * 90)) }}px; width: 70%"></div>
                                <div class="text-muted" style="font-size: .65rem">next</div>
                            </div>
                        </div>
                        <div class="small text-muted mt-2">Smoothed rate {{ $n($line->weekly_rate) }} / week, trend {{ (float) $line->trend >= 0 ? '+' : '' }}{{ $n($line->trend) }} / week ({{ collect($line->drivers)->firstWhere('driver', 'Forecast model') ? 'ML service, see the drivers' : "Holt's method, α ".config('forecast.alpha').', β '.config('forecast.beta') }}).</div>
                    </div>
                    <div class="col-lg-6">
                        <table class="table table-sm mb-3">
                            <tr><th class="fw-normal text-muted">History-based demand</th><td class="text-end">{{ $n($line->forecast_qty) }}</td></tr>
                            <tr><th class="fw-normal text-muted">Entitlements still to collect</th><td class="text-end">{{ $n($line->planned_qty) }}</td></tr>
                            <tr><th class="fw-normal text-muted">Hazard uplift</th><td class="text-end">{{ (float) $line->uplift_pct > 0 ? '+'.$n($line->uplift_pct).'%' : '—' }}</td></tr>
                            <tr class="fw-semibold"><th>Recommended for {{ $run->horizon_days }} days</th><td class="text-end">{{ $n($line->recommended_qty) }} {{ $line->item->unit }}</td></tr>
                            <tr><th class="fw-normal text-muted">Usable stock in {{ $point->warehouse?->code ?? '—' }}</th><td class="text-end">{{ $n($line->stock_available) }}</td></tr>
                            <tr class="{{ $line->hasShortfall() ? 'table-danger fw-semibold' : 'table-success' }}"><th>{{ $line->hasShortfall() ? 'Shortfall to pre-position' : 'Covered' }}</th><td class="text-end">{{ $line->hasShortfall() ? $n($line->shortfall).' '.$line->item->unit : $line->coveragePct().'%' }}</td></tr>
                        </table>
                        <ul class="small text-muted mb-0 ps-3">
                            @foreach($line->drivers as $d)<li><strong>{{ $d['driver'] }}:</strong> {{ $d['detail'] }}</li>@endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</x-app-layout>
