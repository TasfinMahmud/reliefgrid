<x-app-layout :title="'Risk · '.$block->code">
    <x-slot name="header">
        <div>
            <h1>{{ $block->display_name }} @if($score)<x-badge :status="$score->tier" class="align-middle fs-6" />@endif</h1>
            <div class="text-muted small">{{ $block->camp }} · population ≈ {{ number_format($block->estimated_population ?? 0) }}@if($score) · scored {{ $score->computed_at->format('d M Y H:i') }}@endif</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('risk.index') }}" class="btn btn-outline-secondary btn-sm">All blocks</a>
        </div>
    </x-slot>

    @if($score)
        <div class="alert alert-light border small mb-4"><strong>{{ $score->tier->label() }} risk:</strong> {{ $score->tier->guidance() }}</div>
        <div class="row g-4 mb-4">
            @foreach(['landslide' => ['Landslide', $score->landslide_score, 'bg-danger'], 'flood' => ['Flood', $score->flood_score, 'bg-primary']] as $hazard => [$label, $value, $bar])
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">{{ $label }} score</span><span class="fs-5 fw-bold">{{ $value }} <span class="small text-muted fw-normal">/ 100</span></span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light"><tr><th>Driver</th><th>Value</th><th style="width: 35%">Points</th></tr></thead>
                                <tbody>
                                @foreach(collect($score->drivers)->where('hazard', $hazard) as $d)
                                    <tr>
                                        <td>{{ $d['factor'] }}</td>
                                        <td class="small">{{ $d['value'] }}</td>
                                        <td><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar {{ $bar }}" style="width: {{ $d['max'] > 0 ? 100 * $d['points'] / $d['max'] : 0 }}%"></div></div><span class="small text-nowrap">{{ $d['points'] }} / {{ $d['max'] }}</span></div></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="alert alert-info">This block has not been scored yet. Save its terrain or record rainfall to score it.</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Terrain survey</div>
                @can('record', \App\Models\BlockRiskScore::class)
                    <form method="POST" action="{{ route('risk.blocks.profile', $block) }}" class="card-body">
                        @csrf
                        <div class="row g-2">
                            <div class="col-6"><label class="form-label small required" for="slope_degrees">Average slope (°)</label><input id="slope_degrees" name="slope_degrees" type="number" step="0.1" min="0" max="80" class="form-control form-control-sm" value="{{ old('slope_degrees', $profile->slope_degrees) }}" required></div>
                            <div class="col-6"><label class="form-label small" for="height_above_stream_m">Height above stream (m)</label><input id="height_above_stream_m" name="height_above_stream_m" type="number" step="0.1" min="0" class="form-control form-control-sm" value="{{ old('height_above_stream_m', $profile->height_above_stream_m) }}"></div>
                            <div class="col-6"><label class="form-label small" for="distance_to_stream_m">Distance to stream (m)</label><input id="distance_to_stream_m" name="distance_to_stream_m" type="number" min="0" class="form-control form-control-sm" value="{{ old('distance_to_stream_m', $profile->distance_to_stream_m) }}"></div>
                            <div class="col-6"><label class="form-label small required" for="drainage">Drainage</label>
                                <select id="drainage" name="drainage" class="form-select form-select-sm">@foreach(\App\Models\BlockRiskProfile::DRAINAGE as $v => $l)<option value="{{ $v }}" @selected(old('drainage', $profile->drainage) === $v)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-6"><label class="form-label small required" for="vegetation_cover">Vegetation cover</label>
                                <select id="vegetation_cover" name="vegetation_cover" class="form-select form-select-sm">@foreach(\App\Models\BlockRiskProfile::VEGETATION as $v => $l)<option value="{{ $v }}" @selected(old('vegetation_cover', $profile->vegetation_cover) === $v)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-12"><label class="form-label small" for="notes">Notes</label><input id="notes" name="notes" class="form-control form-control-sm" maxlength="1000" value="{{ old('notes', $profile->notes) }}"></div>
                        </div>
                        <button class="btn btn-outline-secondary btn-sm mt-3">Save and rescore</button>
                    </form>
                @else
                    <div class="card-body small">
                        Slope {{ $profile->slope_degrees ?? '—' }}° · {{ $profile->height_above_stream_m ?? '—' }} m above stream · {{ $profile->distance_to_stream_m ?? '—' }} m from stream · drainage {{ $profile->drainage }} · vegetation {{ $profile->vegetation_cover }}
                    </div>
                @endcan
            </div>

            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Rainfall (last 14 readings)</span>
                    @can('record', \App\Models\BlockRiskScore::class)<a href="{{ route('risk.rainfall') }}" class="small">Record</a>@endcan
                </div>
                <ul class="list-group list-group-flush small">
                    @forelse($rainfall as $r)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ $r->reading_date->format('D d M') }}</span><span><span class="fw-semibold">{{ $r->rainfall_mm }} mm</span> <span class="text-muted">{{ $r->source }}</span></span></li>
                    @empty
                        <li class="list-group-item text-muted">No readings.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Score history</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Scored</th><th>Tier</th><th class="text-end">Landslide</th><th class="text-end">Flood</th><th class="text-end">Rain</th><th>By</th></tr></thead>
                        <tbody>
                        @forelse($history as $h)
                            <tr>
                                <td class="small text-nowrap">{{ $h->computed_at->format('d M Y H:i') }}</td>
                                <td><x-badge :status="$h->tier" /></td>
                                <td class="text-end">{{ $h->landslide_score }}</td>
                                <td class="text-end">{{ $h->flood_score }}</td>
                                <td class="text-end small">{{ $h->inputs['rain_mm'] ?? 0 }} mm</td>
                                <td class="small">{{ $h->computedBy?->name ?? 'system' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">No history.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
