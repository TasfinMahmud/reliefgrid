{{-- Feature 6 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Demand forecast{{ $run ? ' · next '.$run->horizon_days.' days' : '' }}</span>
        <a href="{{ route('forecasts.index') }}" class="small">All points</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Point</th><th>Item</th><th class="text-end">Needed</th><th class="text-end">In stock</th><th style="width: 28%">Coverage</th></tr></thead>
            <tbody>
            @forelse($lines as $line)
                <tr>
                    <td><a href="{{ route('forecasts.point', $line->point) }}">{{ $line->point->code }}</a></td>
                    <td>{{ $line->item->name }}</td>
                    <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->recommended_qty, 2, '.', ''), '0'), '.') }} {{ $line->item->unit }}</td>
                    <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->stock_available, 2, '.', ''), '0'), '.') }}</td>
                    <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar {{ $line->hasShortfall() ? 'bg-danger' : 'bg-success' }}" style="width: {{ $line->coveragePct() }}%"></div></div><span class="small">{{ $line->coveragePct() }}%</span></div></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No forecast yet. Generate one from the Demand forecasts page.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
