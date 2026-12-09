{{-- Feature 4 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Registrations to review</span>
        <a href="{{ route('review.index') }}" class="small">Review queue</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light"><tr><th>Type</th><th>Household</th><th>Looks like</th><th class="text-end">Score</th><th>Found</th></tr></thead>
            <tbody>
            @forelse($flags as $flag)
                <tr>
                    <td><x-badge :status="$flag->type" /></td>
                    <td><a href="{{ route('review.show', $flag) }}">{{ $flag->household->code }}</a> <span class="small text-muted">{{ $flag->household->head_name }}</span></td>
                    <td class="small">
                        @if($flag->isDuplicate())
                            {{ $flag->relatedHousehold->code }} · {{ $flag->relatedHousehold->head_name }}
                        @else
                            {{ $flag->signals[0]['signal'] ?? '' }}
                        @endif
                    </td>
                    <td class="text-end">{{ $flag->isDuplicate() ? $flag->score : '—' }}</td>
                    <td class="small text-muted text-nowrap">{{ $flag->detected_at->format('d M') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">Nothing waiting for review.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
