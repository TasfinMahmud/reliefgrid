@php($urgencyClass = fn ($u) => match ($u) { 'critical' => 'bg-danger', 'high' => 'bg-warning text-dark', 'normal' => 'bg-info text-dark', default => 'bg-light text-dark border' })
@php($analysis = $intake->analysis ?? [])
@php($scores = collect($analysis['scores'] ?? [])->filter(fn ($v) => $v > 0)->sortDesc())
<x-app-layout :title="$intake->code">
    <x-slot name="header">
        <div>
            <h1>{{ $intake->code }} <x-badge :status="$intake->status" class="align-middle fs-6" />@if($intake->sensitive) <span class="badge bg-dark align-middle fs-6">restricted</span>@endif</h1>
            <div class="text-muted small">{{ \App\Models\ComplaintIntake::CHANNELS[$intake->channel] ?? $intake->channel }}{{ $intake->sender ? ' from '.$intake->sender : ' (anonymous)' }} · received {{ $intake->received_at->format('d M Y H:i') }} · logged by {{ $intake->loggedBy->name }} · {{ $intake->languageLabel() }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('triage', $intake)
                @if($canConvert)
                    <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#convertModal">Open grievance</button>
                @endif
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#reviewModal">Confirm / correct triage</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#dismissModal">Dismiss</button>
            @endcan
            <a href="{{ route('triage.index') }}" class="btn btn-outline-secondary btn-sm">Inbox</a>
        </div>
    </x-slot>

    @if($intake->repeatOf)
        <div class="alert alert-warning">Looks like a repeat of <a href="{{ route('triage.show', $intake->repeatOf) }}" class="alert-link">{{ $intake->repeatOf->code }}</a> ({{ $intake->repeatOf->received_at->format('d M') }}, {{ $intake->repeatOf->status->label() }}){{ $intake->repeatOf->grievance_id ? ' – a grievance already exists for it.' : '.' }}</div>
    @endif
    @if($grievance)
        <div class="alert alert-success">Grievance <a href="{{ route('grievances.show', $grievance) }}" class="alert-link">{{ $grievance->code }}</a> was opened from this complaint ({{ $grievance->status->label() }}).</div>
    @elseif($intake->status === \App\Enums\IntakeStatus::Dismissed)
        <div class="alert alert-light border">Dismissed by {{ $intake->reviewedBy?->name }} on {{ $intake->reviewed_at?->format('d M Y H:i') }}: {{ $intake->decision_note }}</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">What the complainant said</div>
                <div class="card-body"><p class="mb-0 fs-5" style="white-space: pre-wrap">{{ $intake->raw_text }}</p></div>
            </div>
            @if($intake->repeats->isNotEmpty())
                <div class="card shadow-sm">
                    <div class="card-header fw-semibold">Later complaints that repeat this one</div>
                    <ul class="list-group list-group-flush small">
                        @foreach($intake->repeats as $r)<li class="list-group-item"><a href="{{ route('triage.show', $r) }}">{{ $r->code }}</a> · {{ $r->received_at->format('d M H:i') }} · {{ \Illuminate\Support\Str::limit($r->raw_text, 80) }}</li>@endforeach
                    </ul>
                </div>
            @endif
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">Triage suggestion</span><span class="small text-muted">{{ ($analysis['method'] ?? 'keywords') === 'ml-service' ? 'ML service' : 'keyword model' }}</span></div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-4">Category</dt>
                        <dd class="col-8">{{ $intake->suggested_category ? (config('triage.categories.'.$intake->suggested_category.'.label')) : (($analysis['method'] ?? 'keywords') === 'ml-service' ? 'Not recognised as a complaint – choose one' : 'No keyword matched – choose one') }}
                            @if($intake->suggested_category)<span class="badge {{ $intake->isConfident() ? 'bg-success' : 'bg-warning text-dark' }}">{{ $intake->confidence }}% confident</span>@endif</dd>
                        <dt class="col-4">Urgency</dt><dd class="col-8"><span class="badge {{ $urgencyClass($intake->suggested_urgency) }}">{{ ucfirst($intake->suggested_urgency ?? '—') }}</span>@if(! empty($analysis['urgency_hits'])) <span class="text-muted">raised by: {{ implode(', ', $analysis['urgency_hits']) }}</span>@endif</dd>
                        <dt class="col-4">Language</dt><dd class="col-8">{{ $intake->languageLabel() }}</dd>
                        <dt class="col-4">Block mentioned</dt><dd class="col-8">{{ $intake->suggestedBlock?->display_name ?? 'none found' }}</dd>
                        <dt class="col-4">Restricted</dt><dd class="col-8">{{ $intake->sensitive ? 'Yes – management, receiver and assigned officer only' : 'No' }}</dd>
                    </dl>
                    @if($scores->isNotEmpty())
                        <hr>
                        <div class="small text-muted mb-1">{{ ($analysis['method'] ?? 'keywords') === 'ml-service' ? 'Model probability per category (keywords found beside it)' : 'Keyword evidence' }}</div>
                        @foreach($scores as $category => $score)
                            <div class="d-flex align-items-center gap-2 small mb-1">
                                <span style="width: 42%">{{ config("triage.categories.{$category}.label") }}</span>
                                <div class="progress flex-grow-1" style="height: 8px"><div class="progress-bar {{ $loop->first ? 'bg-success' : 'bg-secondary' }}" style="width: {{ round($score / max(1, $scores->max()) * 100) }}%"></div></div>
                                <span class="text-muted text-nowrap">@if(($analysis['method'] ?? 'keywords') === 'ml-service'){{ (int) $score }}% @endif {{ implode(', ', $analysis['keywords'][$category] ?? []) }}</span>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
            @if($intake->final_category)
                <div class="card shadow-sm">
                    <div class="card-header fw-semibold">Reviewer's decision</div>
                    <div class="card-body small">
                        <div>{{ $intake->categoryLabel() }} · <span class="badge {{ $urgencyClass($intake->final_urgency) }}">{{ ucfirst($intake->final_urgency) }}</span>
                            @if($intake->final_category === $intake->suggested_category && $intake->final_urgency === $intake->suggested_urgency)<span class="text-success">· agreed with the suggestion</span>@else<span class="text-warning">· corrected the suggestion</span>@endif</div>
                        <div class="text-muted">by {{ $intake->reviewedBy?->name }} on {{ $intake->reviewed_at?->format('d M Y H:i') }}{{ $intake->decision_note ? ' – '.$intake->decision_note : '' }}</div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @can('triage', $intake)
        @php($cat = old('category', $intake->category() ?? 'services'))
        @php($urg = old('urgency', $intake->urgency() ?? 'normal'))
        <x-modal-form id="reviewModal" title="Confirm or correct the triage" :action="route('triage.review', $intake)" submit="Save">
            <div class="row g-2">
                <div class="col-md-7"><label class="form-label required">Category</label>
                    <select aria-label="Category" name="category" class="form-select" required>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected($cat === $v)>{{ $l }}</option>@endforeach</select></div>
                <div class="col-md-5"><label class="form-label required">Urgency</label>
                    <select aria-label="Urgency" name="urgency" class="form-select" required>@foreach($urgencies as $v => $l)<option value="{{ $v }}" @selected($urg === $v)>{{ $l }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="1000" placeholder="optional"></div>
            </div>
        </x-modal-form>
        @if($canConvert)
            <x-modal-form id="convertModal" title="Open a grievance from this complaint" :action="route('triage.convert', $intake)" submit="Open grievance">
                <div class="row g-2">
                    <div class="col-md-7"><label class="form-label required">Category</label>
                        <select aria-label="Category" name="category" class="form-select" required>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected($cat === $v)>{{ $l }}</option>@endforeach</select></div>
                    <div class="col-md-5"><label class="form-label required">Urgency</label>
                        <select aria-label="Urgency" name="urgency" class="form-select" required>@foreach($urgencies as $v => $l)<option value="{{ $v }}" @selected($urg === $v)>{{ $l }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Subject</label><input name="subject" class="form-control" value="{{ old('subject', $intake->subject()) }}" minlength="5" maxlength="150"></div>
                    <div class="col-md-6"><label class="form-label">Household code</label><input name="household_code" class="form-control" value="{{ old('household_code') }}" maxlength="20" placeholder="HH-000012 (optional)"><x-input-error for="household_code" /></div>
                    <div class="col-md-6"><label class="form-label">Block</label>
                        <select aria-label="Block" name="block_id" class="form-select"><option value="">—</option>@foreach($blocks as $b)<option value="{{ $b->id }}" @selected((string) old('block_id', $intake->suggested_block_id) === (string) $b->id)>{{ $b->display_name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Complainant name</label><input name="complainant_name" class="form-control" value="{{ old('complainant_name') }}" maxlength="120" placeholder="leave empty for an anonymous case"></div>
                    <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="1000" placeholder="optional"></div>
                </div>
            </x-modal-form>
        @endif
        <x-modal-form id="dismissModal" title="Dismiss this complaint" :action="route('triage.dismiss', $intake)" submit="Dismiss" submitClass="btn-outline-secondary">
            <label class="form-label required">Why (not a complaint, spam, duplicate already handled…)</label>
            <textarea name="reason" rows="3" class="form-control" required minlength="5" maxlength="1000"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
