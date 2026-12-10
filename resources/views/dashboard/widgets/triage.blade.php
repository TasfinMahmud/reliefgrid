{{-- Feature 10 dashboard panel --}}
@php($urgencyClass = fn ($u) => match ($u) { 'critical' => 'bg-danger', 'high' => 'bg-warning text-dark', 'normal' => 'bg-info text-dark', default => 'bg-light text-dark border' })
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Complaints to triage</span>
        <a href="{{ route('triage.index') }}" class="small">Triage inbox</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Complaint</th><th>Suggested</th><th>Urgency</th><th>Language</th><th>Received</th></tr></thead>
            <tbody>
            @forelse($intakes as $i)
                <tr>
                    <td><a href="{{ route('triage.show', $i) }}">{{ $i->code }}</a> <span class="small text-muted">{{ \Illuminate\Support\Str::limit($i->subject(), 40) }}</span></td>
                    <td class="small">{{ $i->categoryLabel() }}@if($i->sensitive) <span class="badge bg-dark">restricted</span>@endif</td>
                    <td><span class="badge {{ $urgencyClass($i->suggested_urgency) }}">{{ ucfirst($i->suggested_urgency ?? '—') }}</span></td>
                    <td class="small">{{ $i->languageLabel() }}</td>
                    <td class="small text-muted text-nowrap">{{ $i->received_at->format('d M H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">Nothing waiting for triage.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
