<x-app-layout title="Reports">
    <x-slot name="header">
        <div>
            <h1>Coordination dashboard</h1>
            <div class="text-muted small">Programme indicators across every feature for one period – for coordination meetings, situation reports and donors.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('reports.print', $query) }}" class="btn btn-outline-secondary btn-sm" target="_blank">Print view</a>
            <a href="{{ route('reports.export', $query) }}" class="btn btn-rg btn-sm">Export CSV</a>
            @can('create', \App\Models\ReportShare::class)
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#shareModal">Create donor link</button>
            @endcan
        </div>
    </x-slot>

    <form method="GET" class="row g-2 align-items-end mb-3" x-data="{ preset: @js($period['preset']) }">
        <div class="col-md-3">
            <label class="form-label small mb-1" for="period">Period</label>
            <select id="period" name="period" class="form-select" x-model="preset">
                @foreach($periods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2" x-show="preset === 'custom'"><label class="form-label small mb-1" for="from">From</label><input id="from" type="date" name="from" class="form-control" value="{{ request('from', $period['from']->toDateString()) }}"></div>
        <div class="col-md-2" x-show="preset === 'custom'"><label class="form-label small mb-1" for="to">To</label><input id="to" type="date" name="to" class="form-control" value="{{ request('to', $period['to']->toDateString()) }}"></div>
        <div class="col-md-3">
            <label class="form-label small mb-1" for="block">Block</label>
            <select id="block" name="block" class="form-select"><option value="">Whole programme</option>@foreach($blocks as $b)<option value="{{ $b->id }}" @selected($block?->id === $b->id)>{{ $b->display_name }}</option>@endforeach</select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Show</button></div>
    </form>

    <div class="d-flex justify-content-between align-items-baseline mb-2">
        <h2 class="h5 mb-0">{{ $period['label'] }}{{ $block ? ' · '.$block->display_name : '' }}</h2>
        <span class="small text-muted">{{ $period['from']->format('d M Y') }} – {{ $period['to']->format('d M Y') }} · figures as of {{ now()->format('d M Y H:i') }}</span>
    </div>

    <div class="row g-3 mb-4">
        @foreach($headline as $h)
            <div class="col-6 col-md-4 col-xl-2"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">{{ $h['label'] }}</div><div class="stat-value">{{ \App\Services\ReportingService::format($h) }}@if($h['unit'])<span class="fs-6 text-muted"> {{ $h['unit'] }}</span>@endif</div><div class="small text-muted">{{ $h['note'] ?? $h['section'] }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        @foreach($sections as $section)
            <div class="col-md-6 col-xl-4">
                <div class="card shadow-sm h-100">
                    <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">{{ $section['title'] }}</span><span class="small text-muted">{{ $section['features'] }}</span></div>
                    <table class="table table-sm mb-0">
                        <tbody>
                        @foreach($section['indicators'] as $ind)
                            <tr>
                                <td>{{ $ind['label'] }}@if($ind['note'])<div class="small text-muted">{{ $ind['note'] }}</div>@endif</td>
                                <td class="text-end fw-semibold text-nowrap align-middle">{{ \App\Services\ReportingService::format($ind) }}@if($ind['unit'] && $ind['value'] !== null) <span class="fw-normal small text-muted">{{ $ind['unit'] }}</span>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    @if($byBlock->isNotEmpty())
        <div class="card shadow-sm mb-4">
            <div class="card-header fw-semibold">By block · {{ $period['label'] }}</div>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0 align-middle">
                    <thead class="table-light"><tr><th>Block</th>@foreach($columns as $c)<th class="{{ ($c['format'] ?? 'int') === 'text' ? '' : 'text-end' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach($byBlock as $row)
                        <tr>
                            <td><a href="{{ route('reports.index', $query + ['block' => $row['block']->id]) }}" class="fw-semibold">{{ $row['block']->code }}</a> <span class="small text-muted">{{ $row['block']->name }}</span></td>
                            @foreach($columns as $key => $c)
                                <td class="{{ ($c['format'] ?? 'int') === 'text' ? '' : 'text-end' }}">{{ \App\Services\ReportingService::format(['value' => $row['values'][$key], 'format' => $c['format'] ?? 'int']) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Donor links</span>
            <span class="small text-muted">public, read-only, aggregated figures only; each link expires</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead class="table-light"><tr><th>Label</th><th>Period</th><th>Block</th><th>Link</th><th>Valid until</th><th class="text-end">Views</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($shares as $share)
                    <tr class="{{ $share->isActive() ? '' : 'text-muted' }}">
                        <td>{{ $share->label }}<div class="small text-muted">by {{ $share->createdBy->name }} · {{ $share->created_at->format('d M Y') }}</div></td>
                        <td class="small text-nowrap">{{ $share->period_from->format('d M Y') }} – {{ $share->period_to->format('d M Y') }}</td>
                        <td class="small">{{ $share->block?->code ?? 'All' }}</td>
                        <td class="small">@if($share->isActive() && auth()->user()->can('create', \App\Models\ReportShare::class))<a href="{{ $share->url() }}" target="_blank">{{ route('reports.donor', '…'.substr($share->token, -6)) }}</a> <button type="button" class="btn btn-link btn-sm p-0 align-baseline" onclick="navigator.clipboard.writeText(@js($share->url())); this.textContent='copied';">copy</button>@elseif($share->isActive())<span class="text-muted">held by management</span>@else—@endif</td>
                        <td class="small text-nowrap">{{ $share->expires_at->format('d M Y') }}</td>
                        <td class="text-end">{{ $share->views }}</td>
                        <td><span class="badge {{ $share->isActive() ? 'bg-success' : 'bg-secondary' }}">{{ $share->statusLabel() }}</span></td>
                        <td class="text-end">@if($share->isActive())@can('revoke', $share)<x-confirm-form :action="route('reports.shares.revoke', $share)" confirm="Revoke this donor link? Anyone with it will no longer see the report."><button class="btn btn-outline-danger btn-sm">Revoke</button></x-confirm-form>@endcan @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No donor links yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('create', \App\Models\ReportShare::class)
        <x-modal-form id="shareModal" title="Create a donor link" :action="route('reports.shares.store')" submit="Create link">
            <p class="small text-muted">Whoever has the link sees this report for the chosen period, recomputed live, until the link expires or is revoked. Only aggregated figures are shown, never a name or a case.</p>
            <div class="row g-3" x-data="{ preset: @js($period['preset']) }">
                <div class="col-12"><label class="form-label required" for="share_label">Label</label><input id="share_label" name="label" class="form-control" value="{{ old('label') }}" maxlength="120" placeholder="Monthly update for the donor consortium" required><x-input-error for="label" /></div>
                <div class="col-md-6"><label class="form-label required" for="share_period">Period</label><select id="share_period" name="period" class="form-select" x-model="preset">@foreach($periods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label required" for="expires_in_days">Valid for (days)</label><input id="expires_in_days" type="number" min="1" max="{{ config('reporting.max_share_expiry_days') }}" name="expires_in_days" class="form-control" value="{{ old('expires_in_days', config('reporting.share_expiry_days')) }}" required><x-input-error for="expires_in_days" /></div>
                <div class="col-md-6" x-show="preset === 'custom'"><label class="form-label" for="share_from">From</label><input id="share_from" type="date" name="from" class="form-control" value="{{ old('from', $period['from']->toDateString()) }}"><x-input-error for="from" /></div>
                <div class="col-md-6" x-show="preset === 'custom'"><label class="form-label" for="share_to">To</label><input id="share_to" type="date" name="to" class="form-control" value="{{ old('to', $period['to']->toDateString()) }}"><x-input-error for="to" /></div>
                <div class="col-12"><label class="form-label" for="share_block">Block</label><select id="share_block" name="block_id" class="form-select"><option value="">Whole programme</option>@foreach($blocks as $b)<option value="{{ $b->id }}" @selected(old('block_id', $block?->id) == $b->id)>{{ $b->display_name }}</option>@endforeach</select></div>
            </div>
        </x-modal-form>
    @endcan
</x-app-layout>
