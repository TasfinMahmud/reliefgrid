{{-- Feature 15 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Highest-risk blocks</span>
        <a href="{{ route('risk.priorities') }}" class="small">Priorities</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Block</th><th>Tier</th><th class="text-end">Landslide</th><th class="text-end">Flood</th><th>Main driver</th></tr></thead>
            <tbody>
            @forelse($scores as $s)
                @php($top = $s->topDriver())
                <tr>
                    <td><a href="{{ route('risk.blocks.show', $s->block) }}">{{ $s->block->code }}</a></td>
                    <td><x-badge :status="$s->tier" /></td>
                    <td class="text-end">{{ $s->landslide_score }}</td>
                    <td class="text-end">{{ $s->flood_score }}</td>
                    <td class="small">{{ $top['factor'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No blocks scored yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
