<x-app-layout :title="$flag->code">
    <x-slot name="header">
        <div>
            <h1>{{ $flag->code }} · {{ $flag->ruleLabel() }} <x-badge :status="$flag->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">{{ $flag->user->name }} ({{ $flag->user->roleLabel() }}) · {{ $flag->window_start->format('d M Y H:i') }} – {{ $flag->window_end->format('d M Y H:i') }} · detected {{ $flag->detected_at->format('d M Y H:i') }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('review', $flag)
                <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#justifyModal">Justified</button>
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#escalateModal">Escalate</button>
                <x-confirm-form :action="route('access.decide', $flag)" confirm="Dismiss this flag as a false alarm?"><input type="hidden" name="status" value="dismissed"><button class="btn btn-outline-secondary btn-sm">Dismiss</button></x-confirm-form>
            @endcan
            <a href="{{ route('access.index') }}" class="btn btn-outline-secondary btn-sm">All flags</a>
        </div>
    </x-slot>

    @if($flag->isOpen() && $flag->user_id === auth()->id())
        <div class="alert alert-info">This flag is about your own access; another manager has to decide on it.</div>
    @endif
    @if(! $flag->isOpen())
        <div class="alert {{ $flag->status->value === 'escalated' ? 'alert-danger' : 'alert-light border' }}">
            <strong>{{ $flag->status->label() }}</strong> by {{ $flag->reviewedBy?->name }} on {{ $flag->reviewed_at?->format('d M Y H:i') }}@if($flag->review_note): {{ $flag->review_note }}@endif
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">What was matched</div>
                <div class="card-body small">
                    <p class="mb-2"><strong>Rule:</strong> {{ $flag->ruleLabel() }} – {{ $flag->ruleDescription() }}.</p>
                    <p class="mb-2"><strong>Records:</strong> {{ $flag->records }} distinct in the window ({{ $flag->details['first'] ?? '' }} → {{ $flag->details['last'] ?? '' }}).</p>
                    <p class="mb-2"><strong>Actions:</strong> @foreach($flag->details['routes'] ?? [] as $action => $n){{ $action }} ×{{ $n }}@if(! $loop->last), @endif @endforeach</p>
                    <p class="mb-0"><strong>Sample:</strong> {{ implode(', ', $flag->details['sample'] ?? []) }}</p>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Other flags for this user</div>
                <ul class="list-group list-group-flush">
                    @forelse($otherFlags as $o)
                        <li class="list-group-item small d-flex justify-content-between"><a href="{{ route('access.show', $o) }}">{{ $o->code }} · {{ $o->ruleLabel() }}</a><x-badge :status="$o->status" /></li>
                    @empty
                        <li class="list-group-item small text-muted">None.</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Accesses in the window</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>When</th><th>Action</th><th>Record</th><th>IP</th></tr></thead>
                        <tbody>
                        @foreach($logs as $l)
                            <tr>
                                <td class="small text-nowrap">{{ $l->accessed_at->format('d M H:i:s') }}</td>
                                <td class="small">{{ $l->action }}</td>
                                <td class="small">@if($l->subjectUrl())<a href="{{ $l->subjectUrl() }}">{{ $l->subject() }}</a>@else{{ $l->subject() }}@endif</td>
                                <td class="small text-muted">{{ $l->ip }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('review', $flag)
        <x-modal-form id="justifyModal" title="Mark as justified" :action="route('access.decide', $flag)" submit="Justified" submitClass="btn-success">
            <input type="hidden" name="status" value="justified">
            <label class="form-label required" for="justify_note">Why this access was legitimate</label>
            <textarea id="justify_note" name="note" rows="3" class="form-control" maxlength="500" required placeholder="Verification visit on block B-03 before the December distribution"></textarea>
            <x-input-error for="note" />
        </x-modal-form>
        <x-modal-form id="escalateModal" title="Escalate" :action="route('access.decide', $flag)" submit="Escalate" submitClass="btn-danger">
            <input type="hidden" name="status" value="escalated">
            <p class="small text-muted">Escalation records that the pattern could not be explained and has been passed to the data-protection focal point.</p>
            <label class="form-label required" for="escalate_note">Note</label>
            <textarea id="escalate_note" name="note" rows="3" class="form-control" maxlength="500" required></textarea>
            <x-input-error for="note" />
        </x-modal-form>
    @endcan
</x-app-layout>
