{{-- Feature 20 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">{{ $period['label'] }} at a glance</span>
        <a href="{{ route('reports.index') }}" class="small">Full report</a>
    </div>
    <table class="table table-sm mb-0">
        <tbody>
        @forelse($headline as $h)
            <tr><td>{{ $h['label'] }}<span class="small text-muted"> · {{ $h['note'] ?? $h['section'] }}</span></td><td class="text-end fw-semibold">{{ \App\Services\ReportingService::format($h) }}@if($h['unit']) <span class="fw-normal small text-muted">{{ $h['unit'] }}</span>@endif</td></tr>
        @empty
            <tr><td class="text-muted">No indicators yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
