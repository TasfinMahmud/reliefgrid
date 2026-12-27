{{-- Feature 18 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Reforestation plots to visit</span>
        <a href="{{ route('reforestation.index') }}" class="small">All plots</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Plot</th><th>Block</th><th class="text-end">Survival</th><th>Why</th></tr></thead>
            <tbody>
            @forelse($attention as $p)
                <tr class="{{ $p->needsReplanting() ? 'table-danger' : 'table-warning' }}">
                    <td><a href="{{ route('reforestation.show', $p) }}">{{ $p->code }}</a> <span class="small text-muted">{{ $p->name }}</span></td>
                    <td>{{ $p->block->code }}</td>
                    <td class="text-end">{{ $p->survivalPct() !== null ? $p->survivalPct().'%' : '—' }}</td>
                    <td class="small">{{ $p->needsReplanting() ? 'below '.config('reforestation.survival_threshold_pct').'%: replant' : 'survey overdue' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">Every planted plot has been surveyed recently and is above the survival threshold.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
