@php($a = $flag->household)
@php($b = $flag->relatedHousehold)
<x-app-layout :title="'Review flag #'.$flag->id">
    <x-slot name="header">
        <div>
            <h1>{{ $flag->type->label() }} <x-badge :status="$flag->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">
                @if($flag->isDuplicate())
                    {{ $a->code }} and {{ $b->code }} · score {{ $flag->score }} / 100 ({{ $flag->likelihood() }}) · found {{ $flag->detected_at->format('d M Y H:i') }}, last seen {{ $flag->last_seen_at->format('d M Y H:i') }}
                @else
                    {{ $a->code }} · {{ $flag->signals[0]['signal'] ?? '' }} · found {{ $flag->detected_at->format('d M Y H:i') }}
                @endif
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('review', $flag)
                @if($flag->isDuplicate())
                    <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#confirmModal">Confirm duplicate</button>
                @else
                    <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#resolveModal">Record as checked</button>
                @endif
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#dismissModal">Dismiss</button>
            @endcan
            <a href="{{ route('review.index') }}" class="btn btn-outline-secondary btn-sm">Queue</a>
        </div>
    </x-slot>

    @if(! $flag->isPending())
        <div class="alert alert-light border">
            <strong>{{ $flag->status->label() }}</strong>@if($flag->resolution): {{ $flag->resolution }}@endif
            @if($flag->reviewedBy) · by {{ $flag->reviewedBy->name }} on {{ $flag->reviewed_at?->format('d M Y H:i') }}@endif
            @if($flag->review_note)<div class="small text-muted mt-1">{{ $flag->review_note }}</div>@endif
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-{{ $flag->isDuplicate() ? 8 : 6 }}">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">{{ $flag->isDuplicate() ? 'Side by side' : 'Household record' }}</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th style="width: 22%"></th><th><a href="{{ route('households.show', $a) }}">{{ $a->code }}</a></th>@if($b)<th><a href="{{ route('households.show', $b) }}">{{ $b->code }}</a></th>@endif</tr></thead>
                        <tbody>
                        @php($rows = [
                            ['Head of household', fn ($h) => $h->head_name, true],
                            ['Sex / age', fn ($h) => trim(ucfirst((string) $h->head_sex).' '.($h->head_age ? $h->head_age.' years' : '')), false],
                            ['Phone', fn ($h) => $h->phone ?? '—', true],
                            ['Block', fn ($h) => $h->block->display_name, true],
                            ['Shelter', fn ($h) => $h->shelter_number ?? '—', true],
                            ['Household size', fn ($h) => $h->household_size, true],
                            ['Status', fn ($h) => $h->status->label(), false],
                            ['Active token', fn ($h) => $h->activeToken?->shortUid() ?? 'none', false],
                            ['Registered', fn ($h) => $h->created_at->format('d M Y').' by '.($h->registeredBy?->name ?? '—'), false],
                        ])
                        @foreach($rows as [$label, $value, $compare])
                            @php($same = $b && $compare && $value($a) !== '—' && (string) $value($a) === (string) $value($b))
                            <tr>
                                <th class="text-muted fw-normal">{{ $label }}</th>
                                <td class="{{ $same ? 'table-warning' : '' }}">{{ $value($a) }}</td>
                                @if($b)<td class="{{ $same ? 'table-warning' : '' }}">{{ $value($b) }}</td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-{{ $flag->isDuplicate() ? 4 : 6 }}">
            <div class="card shadow-sm mb-4">
                <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">Why it was flagged</span>@if($flag->isDuplicate())<span class="small text-muted">scored by the {{ $flag->scoredBy() }}</span>@endif</div>
                <ul class="list-group list-group-flush">
                    @foreach($flag->signals as $signal)
                        <li class="list-group-item d-flex justify-content-between gap-2">
                            <div><div>{{ $signal['signal'] }}</div><div class="small text-muted">{{ $signal['detail'] }}</div></div>
                            @if($flag->isDuplicate())<span class="badge bg-warning text-dark align-self-center">+{{ $signal['points'] }}</span>@endif
                        </li>
                    @endforeach
                    @if($flag->isDuplicate())
                        <li class="list-group-item d-flex justify-content-between fw-semibold"><span>Score</span><span>{{ $flag->score }} / 100 (flagged at {{ config('duplicates.threshold') }})</span></li>
                    @endif
                </ul>
            </div>

            @if($otherFlags->isNotEmpty())
                <div class="card shadow-sm">
                    <div class="card-header fw-semibold">Other flags for {{ $a->code }}</div>
                    <ul class="list-group list-group-flush small">
                        @foreach($otherFlags as $other)
                            <li class="list-group-item d-flex justify-content-between">
                                <a href="{{ route('review.show', $other) }}">{{ $other->type->label() }}@if($other->isDuplicate()) with {{ $other->household_id === $a->id ? $other->relatedHousehold->code : $other->household->code }}@endif</a>
                                <x-badge :status="$other->status" />
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>

    @can('review', $flag)
        @if($flag->isDuplicate())
            <x-modal-form id="confirmModal" title="Confirm duplicate registration" :action="route('review.confirm', $flag)" submit="Confirm and deactivate" submitClass="btn-danger">
                <p class="small text-muted">The household you keep stays active. The other one is deactivated, its token is revoked and the reason is written to its history.</p>
                <div class="mb-3">
                    <div class="form-check"><input class="form-check-input" type="radio" name="keep" id="keep_a" value="{{ $a->id }}" checked><label class="form-check-label" for="keep_a">Keep <strong>{{ $a->code }}</strong> ({{ $a->head_name }}, registered {{ $a->created_at->format('d M Y') }})</label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="keep" id="keep_b" value="{{ $b->id }}"><label class="form-check-label" for="keep_b">Keep <strong>{{ $b->code }}</strong> ({{ $b->head_name }}, registered {{ $b->created_at->format('d M Y') }})</label></div>
                </div>
                <label for="confirm_note" class="form-label">Note</label>
                <textarea id="confirm_note" name="note" rows="2" class="form-control" maxlength="1000" placeholder="e.g. Same family – re-registered after losing the card"></textarea>
            </x-modal-form>
        @else
            <x-modal-form id="resolveModal" title="Record the anomaly as checked" :action="route('review.resolve', $flag)" submit="Record">
                <p class="small text-muted">Correct the household record first if needed (<a href="{{ route('households.edit', $a) }}">edit {{ $a->code }}</a>), then say what you found.</p>
                <textarea name="note" rows="3" class="form-control" required minlength="5" maxlength="1000" placeholder="e.g. Verified with the block leader: 16 members in one shelter"></textarea>
            </x-modal-form>
        @endif
        <x-modal-form id="dismissModal" title="Dismiss this flag" :action="route('review.dismiss', $flag)" submit="Dismiss" submitClass="btn-outline-secondary">
            <label for="dismiss_note" class="form-label required">Why it is not a problem</label>
            <textarea id="dismiss_note" name="note" rows="3" class="form-control" required minlength="5" maxlength="1000" placeholder="e.g. Two brothers' families sharing one phone"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
