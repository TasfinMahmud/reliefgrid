{{-- Feature 13 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Severely damaged shelters</span>
        <a href="{{ route('damage.index') }}" class="small">All assessments</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Assessment</th><th>Shelter</th><th>Grade</th><th class="text-end">Score</th><th>Occupied</th></tr></thead>
            <tbody>
            @forelse($assessments as $a)
                <tr>
                    <td><a href="{{ route('damage.show', $a) }}">{{ $a->code }}</a>{{ $a->isFinal() ? '' : ' (draft)' }}</td>
                    <td class="small">{{ $a->block->code }}{{ $a->shelter_number ? ' · '.$a->shelter_number : '' }} {{ $a->household?->head_name }}</td>
                    <td><x-badge :status="$a->grade" /></td>
                    <td class="text-end">{{ $a->score }}</td>
                    <td class="small">{{ $a->occupied ? 'yes' : 'no' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">No shelter graded major or destroyed.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
