<x-app-layout :title="$grievance->code">
    <x-slot name="header">
        <div>
            <h1>{{ $grievance->code }} · {{ $grievance->subject }}</h1>
            <div class="d-flex flex-wrap gap-2 align-items-center small">
                <x-badge :status="$grievance->status" />
                <span class="badge {{ $grievance->urgency->badgeClass() }}">{{ $grievance->urgency->label() }} urgency</span>
                <span class="text-muted">{{ $grievance->category->label() }}</span>
                @if($grievance->category->isSensitive())<span class="badge bg-dark">restricted visibility</span>@endif
                @if($grievance->escalation_level)<span class="badge bg-danger">escalated – level {{ $grievance->escalation_level }}</span>@endif
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('act', $grievance)
                <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#actionModal">Record action</button>
            @endcan
            @can('respond', $grievance)
                <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#respondModal">Record response to complainant</button>
            @endcan
            @can('close', $grievance)
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#closeModal">Close case</button>
            @endcan
            @can('reopen', $grievance)
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#reopenModal">Reopen</button>
            @endcan
            {{-- Feature 9 – send the complainant to a partner service (only when that feature is installed) --}}
            @if(\Illuminate\Support\Facades\Route::has('referrals.create') && ! $grievance->isClosed())
                @can('create', \App\Models\Referral::class)
                    <a href="{{ route('referrals.create', ['grievance' => $grievance->id]) }}" class="btn btn-outline-primary btn-sm">Refer to partner</a>
                @endcan
            @endif
            <a href="{{ route('grievances.index') }}" class="btn btn-outline-secondary btn-sm">All grievances</a>
        </div>
    </x-slot>

    @if(in_array($grievance->status->value, \App\Enums\GrievanceStatus::awaitingResponse(), true))
        <div class="alert {{ $grievance->isOverdue() ? 'alert-danger' : 'alert-light border' }} d-flex justify-content-between flex-wrap">
            <span>
                <strong>Response due {{ $grievance->due_at->format('d M Y H:i') }}</strong>
                ({{ $grievance->isOverdue() ? 'overdue by '.$grievance->due_at->diffForHumans(null, true) : 'in '.$grievance->due_at->diffForHumans(null, true) }}).
                @if($grievance->isOverdue()) It will be escalated automatically at the next check. @endif
            </span>
            <span class="small text-muted">Deadline for {{ strtolower($grievance->urgency->label()) }} urgency: {{ $grievance->urgency->slaLabel() }}</span>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Complaint</div>
                <div class="card-body small">
                    <p style="white-space: pre-line">{{ $grievance->description }}</p>
                    <dl class="row mb-0">
                        <dt class="col-5">Complainant</dt><dd class="col-7">{{ $grievance->complainantLabel() }}@if($grievance->complainant_contact)<div class="text-muted">{{ $grievance->complainant_contact }}</div>@endif</dd>
                        <dt class="col-5">Household</dt><dd class="col-7">@if($grievance->household)@if(Route::has('households.show'))<a href="{{ route('households.show', $grievance->household) }}">{{ $grievance->household->code }}</a>@else{{ $grievance->household->code }}@endif @else — @endif</dd>
                        <dt class="col-5">Block</dt><dd class="col-7">{{ $grievance->block?->display_name ?? '—' }}</dd>
                        <dt class="col-5">Received</dt><dd class="col-7">{{ $grievance->received_at->format('d M Y H:i') }} via {{ \App\Models\Grievance::CHANNELS[$grievance->channel] ?? $grievance->channel }} ({{ \App\Models\Grievance::LANGUAGES[$grievance->language] ?? $grievance->language }}) by {{ $grievance->receivedBy?->name }}</dd>
                        <dt class="col-5">Assigned to</dt><dd class="col-7">{{ $grievance->assignee?->name ?? 'Not assigned' }}@if($grievance->assigned_at)<div class="text-muted">since {{ $grievance->assigned_at->format('d M Y H:i') }}</div>@endif</dd>
                    </dl>
                </div>
            </div>

            @can('assign', $grievance)
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold">{{ $grievance->assigned_to ? 'Reassign' : 'Assign to an officer' }}</div>
                    <form method="POST" action="{{ route('grievances.assign', $grievance) }}" class="card-body">
                        @csrf
                        <select aria-label="Assigned to" name="assigned_to" class="form-select form-select-sm mb-2" required>
                            <option value="">Choose…</option>
                            @foreach($officers as $o)
                                <option value="{{ $o->id }}" @selected($grievance->assigned_to === $o->id)>{{ $o->name }} ({{ $o->roleLabel() }})</option>
                            @endforeach
                        </select>
                        <input name="note" class="form-control form-control-sm mb-2" maxlength="500" placeholder="Instruction for the officer (optional)">
                        <button class="btn btn-outline-secondary btn-sm">Assign</button>
                    </form>
                </div>
            @endcan

            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Response to the complainant</div>
                <div class="card-body small">
                    @if($grievance->response_delivered_at)
                        <p style="white-space: pre-line">{{ $grievance->response_text }}</p>
                        <div class="text-muted">Delivered {{ $grievance->response_delivered_at->format('d M Y H:i') }} by {{ strtolower(\App\Models\Grievance::RESPONSE_CHANNELS[$grievance->response_channel] ?? $grievance->response_channel) }} · recorded by {{ $grievance->responseRecordedBy?->name }}</div>
                        @if($grievance->closed_at)
                            <div class="text-success mt-2">Closed {{ $grievance->closed_at->format('d M Y H:i') }} by {{ $grievance->closedBy?->name }}{{ $grievance->closure_note ? ': '.$grievance->closure_note : '' }}</div>
                        @endif
                    @else
                        <span class="text-muted">No response delivered yet. The case cannot be closed until one is recorded.</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Accountability trail</div>
                <div class="card-body">
                    <ul class="timeline mb-0">
                        @foreach($grievance->actions as $a)
                            <li>
                                <div class="d-flex justify-content-between gap-2">
                                    <span><span class="badge {{ $a->badgeClass() }} me-1">{{ $a->typeLabel() }}</span>{{ $a->note }}</span>
                                    <span class="small text-muted text-nowrap">{{ $a->created_at->format('d M Y H:i') }}</span>
                                </div>
                                <div class="small text-muted">by {{ $a->user?->name ?? 'ReliefGrid (automatic)' }}</div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @can('act', $grievance)
        <x-modal-form id="actionModal" title="Record action" :action="route('grievances.actions', $grievance)" submit="Save">
            <div class="mb-3">
                <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="kind" id="kind_action" value="action" checked><label class="form-check-label" for="kind_action">Action taken</label></div>
                <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="kind" id="kind_note" value="note"><label class="form-check-label" for="kind_note">Note only</label></div>
            </div>
            <textarea name="note" rows="3" class="form-control" required minlength="5" maxlength="2000" placeholder="e.g. Visited the household, checked the distribution list with the block leader…"></textarea>
        </x-modal-form>
    @endcan

    @can('respond', $grievance)
        <x-modal-form id="respondModal" title="Response delivered to the complainant" :action="route('grievances.respond', $grievance)" submit="Record response">
            <div class="mb-3">
                <label for="response_text" class="form-label required">What the complainant was told</label>
                <textarea id="response_text" name="response_text" rows="4" class="form-control" required minlength="10" maxlength="3000"></textarea>
            </div>
            <div class="row g-2">
                <div class="col-md-6">
                    <label for="response_channel" class="form-label required">How</label>
                    <select id="response_channel" name="response_channel" class="form-select" required>
                        @foreach(\App\Models\Grievance::RESPONSE_CHANNELS as $v => $l)
                            <option value="{{ $v }}" @selected($grievance->anonymous ? $v === 'notice_board' : $v === 'in_person')>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="response_delivered_at" class="form-label required">When</label>
                    <input id="response_delivered_at" type="datetime-local" name="response_delivered_at" class="form-control" value="{{ now()->format('Y-m-d\TH:i') }}" max="{{ now()->format('Y-m-d\TH:i') }}" required>
                </div>
            </div>
        </x-modal-form>
    @endcan

    @can('close', $grievance)
        <x-modal-form id="closeModal" title="Close case" :action="route('grievances.close', $grievance)" submit="Close case" submit-class="btn-success">
            <label for="closure_note" class="form-label">Closing note</label>
            <textarea id="closure_note" name="closure_note" rows="3" class="form-control" maxlength="1000" placeholder="e.g. Complainant satisfied with the answer"></textarea>
        </x-modal-form>
    @endcan

    @can('reopen', $grievance)
        <x-modal-form id="reopenModal" title="Reopen case" :action="route('grievances.reopen', $grievance)" submit="Reopen" submit-class="btn-dark">
            <label for="reason" class="form-label required">Why is it reopened?</label>
            <textarea id="reason" name="reason" rows="3" class="form-control" required minlength="10" maxlength="1000" placeholder="e.g. Complainant came back: the promised replacement was not delivered"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
