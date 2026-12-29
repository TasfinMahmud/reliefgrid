<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $share ? 'Donor report' : 'Report' }} · {{ $period['label'] }} · ReliefGrid</title>
    @vite('resources/js/app.js')
    <style>
        body { background: #fff; }
        .report { max-width: 1100px; margin: 0 auto; }
        .report-header { border-bottom: 3px solid var(--rg-primary); }
        @media print { .card { break-inside: avoid; } a[href]::after { content: ''; } }
    </style>
</head>
<body>
<main class="report p-4">
    <div class="report-header d-flex justify-content-between align-items-end pb-3 mb-4 flex-wrap gap-2">
        <div>
            <div class="text-uppercase small text-muted">{{ config('reporting.organisation') }}</div>
            <h1 class="h2 mb-1">{{ $share ? 'Donor report' : 'Programme report' }} · {{ $period['label'] }}</h1>
            <div class="text-muted">{{ $period['from']->format('d M Y') }} – {{ $period['to']->format('d M Y') }}{{ $block ? ' · '.$block->display_name : ' · whole programme' }} · generated {{ $generatedAt->format('d M Y H:i') }}</div>
        </div>
        <div class="d-flex gap-2 no-print">
            @if($share)
                <a href="{{ route('reports.donor.export', $share->token) }}" class="btn btn-outline-secondary btn-sm">Download CSV</a>
            @else
                <a href="{{ route('reports.export', request()->only(['period', 'from', 'to', 'block'])) }}" class="btn btn-outline-secondary btn-sm">Download CSV</a>
            @endif
            <button type="button" class="btn btn-rg btn-sm" onclick="window.print()">Print / save as PDF</button>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach($headline as $h)
            <div class="col-6 col-md-4 col-lg-2"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">{{ $h['label'] }}</div><div class="stat-value">{{ \App\Services\ReportingService::format($h) }}@if($h['unit'])<span class="fs-6 text-muted"> {{ $h['unit'] }}</span>@endif</div><div class="small text-muted">{{ $h['note'] ?? $h['section'] }}</div></div></div></div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        @foreach($sections as $section)
            <div class="col-md-6 col-lg-4">
                <div class="card h-100">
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
        <div class="card mb-4">
            <div class="card-header fw-semibold">By block</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light"><tr><th>Block</th>@foreach($columns as $c)<th class="{{ ($c['format'] ?? 'int') === 'text' ? '' : 'text-end' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach($byBlock as $row)
                        <tr>
                            <td class="fw-semibold">{{ $row['block']->code }} <span class="fw-normal small text-muted">{{ $row['block']->name }}</span></td>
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

    <p class="small text-muted border-top pt-3">
        Aggregated programme figures from ReliefGrid; no household, person or case is identified in this report.
        @if($share) This link ({{ $share->label }}) is valid until {{ $share->expires_at->format('d M Y') }} and shows live figures for the fixed period above. Counts of complaints, protection cases and referrals below {{ config('reporting.donor.min_count') }} are shown as “fewer than {{ config('reporting.donor.min_count') }}” so that no figure can point at a person. @endif
        Values marked “in the period” count events between the two dates; the others are the position when the report was generated.
    </p>
</main>
</body>
</html>
