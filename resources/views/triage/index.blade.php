@php($urgencyClass = fn ($u) => match ($u) { 'critical' => 'bg-danger', 'high' => 'bg-warning text-dark', 'normal' => 'bg-info text-dark', default => 'bg-light text-dark border' })
<x-app-layout title="Complaint triage">
    <x-slot name="header">
        <div>
            <h1>Complaint triage</h1>
            <div class="text-muted small">Complaints as they arrive by SMS, hotline or help desk, in Bangla or English, with a suggested category and urgency. A person confirms before a grievance is opened.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('create', \App\Models\ComplaintIntake::class)
                <a href="{{ route('triage.create') }}" class="btn btn-rg btn-sm">Log complaint(s)</a>
            @endcan
            @if(\Illuminate\Support\Facades\Route::has('grievances.index'))
                <a href="{{ route('grievances.index') }}" class="btn btn-outline-secondary btn-sm">Grievance queue</a>
            @endif
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><a href="{{ route('triage.index', ['status' => 'new']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">To triage</div><div class="stat-value">{{ $counts['new'] }}</div><div class="small text-muted">{{ $counts['critical'] }} suggested critical</div></div></div></a></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Restricted</div><div class="stat-value">{{ $counts['sensitive'] }}</div><div class="small text-muted">staff conduct / safety, open</div></div></div></div>
        <div class="col-6 col-lg-3"><a href="{{ route('triage.index', ['repeats' => 1]) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Possible repeats</div><div class="stat-value">{{ $counts['repeats'] }}</div><div class="small text-muted">same sender or wording, last {{ config('triage.repeat_window_days') }} days</div></div></div></a></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Suggestion accuracy</div><div class="stat-value">{{ $accuracy['category_agreement'] !== null ? $accuracy['category_agreement'].'%' : '—' }}</div><div class="small text-muted">category agreed on {{ $accuracy['reviewed'] }} reviewed · urgency {{ $accuracy['urgency_agreement'] !== null ? $accuracy['urgency_agreement'].'%' : '—' }}</div></div></div></div>
    </div>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3">
            <select aria-label="Status" name="status" class="form-select">
                <option value="open" @selected($status === 'open')>Open (to triage + reviewed)</option>
                @foreach($statuses as $s)<option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>@endforeach
                <option value="all" @selected($status === 'all')>All</option>
            </select>
        </div>
        <div class="col-md-3">
            <select aria-label="Category" name="category" class="form-select">
                <option value="">Any category</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(request('category') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2">
            <select aria-label="Language" name="language" class="form-select">
                <option value="">Any language</option>
                @foreach($languages as $v => $l)<option value="{{ $v }}" @selected(request('language') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2 d-flex align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" name="repeats" value="1" id="repeats" @checked(request('repeats'))><label class="form-check-label" for="repeats">Repeats only</label></div></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Complaint</th><th>What was said</th><th>Suggested category</th><th>Urgency</th><th>Lang.</th><th>Block</th><th>Received</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($intakes as $i)
                    <tr class="{{ $i->status === \App\Enums\IntakeStatus::New && $i->suggested_urgency === 'critical' ? 'table-danger' : '' }}">
                        <td><a href="{{ route('triage.show', $i) }}" class="fw-semibold">{{ $i->code }}</a><div class="small text-muted">{{ \App\Models\ComplaintIntake::CHANNELS[$i->channel] ?? $i->channel }}{{ $i->sender ? ' · '.$i->sender : '' }}</div></td>
                        <td class="small" style="max-width: 360px">{{ \Illuminate\Support\Str::limit($i->raw_text, 120) }}@if($i->repeat_of_id) <span class="badge bg-light text-dark border">repeat of {{ $i->repeatOf?->code }}</span>@endif</td>
                        <td class="small">{{ $i->categoryLabel() }}@if($i->sensitive) <span class="badge bg-dark">restricted</span>@endif<div class="text-muted">{{ $i->final_category ? 'confirmed' : ($i->confidence ? $i->confidence.'% confident' : 'no keyword matched') }}</div></td>
                        <td><span class="badge {{ $urgencyClass($i->urgency()) }}">{{ ucfirst($i->urgency() ?? '—') }}</span></td>
                        <td class="small">{{ $i->languageLabel() }}</td>
                        <td class="small">{{ $i->suggestedBlock?->code ?? '—' }}</td>
                        <td class="small text-muted text-nowrap">{{ $i->received_at->format('d M H:i') }}</td>
                        <td><x-badge :status="$i->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No complaints match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($intakes->hasPages())<div class="card-footer">{{ $intakes->links() }}</div>@endif
    </div>
</x-app-layout>
