<x-app-layout :title="$referral->code">
    <x-slot name="header">
        <div>
            <h1>{{ $referral->code }} · {{ $referral->person_name }} <x-badge :status="$referral->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small"><x-badge :status="$referral->urgency" /> {{ $referral->service->category->label() }} · {{ $referral->service->name }} ({{ $referral->service->partner->name }})@if($referral->isConfidential()) · <span class="badge bg-dark">confidential</span>@endif</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('act', $referral)
                @if($referral->status === \App\Enums\ReferralStatus::Pending)
                    <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#decideModal">Record partner reply</button>
                @endif
                @if(in_array($referral->status, [\App\Enums\ReferralStatus::Pending, \App\Enums\ReferralStatus::Accepted], true))
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#startModal">Service started</button>
                @endif
                @if(in_array($referral->status, [\App\Enums\ReferralStatus::Accepted, \App\Enums\ReferralStatus::InService], true))
                    <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#completeModal">Complete</button>
                @endif
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#noteModal">Add note</button>
            @endcan
            @can('close', $referral)
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#closeModal">Close without service</button>
            @endcan
            <a href="{{ route('referrals.index') }}" class="btn btn-outline-secondary btn-sm">All referrals</a>
        </div>
    </x-slot>

    @if($referral->isOverdue())
        <div class="alert alert-danger">The partner's reply was due {{ $referral->feedback_due_at->format('d M Y H:i') }} ({{ $referral->feedback_due_at->diffForHumans() }}). Call the focal point: {{ $referral->service->partner->focal_name ?? '—' }} {{ $referral->service->partner->focal_phone ?? '' }}.</div>
    @elseif($referral->status->awaitsFeedback())
        <div class="alert alert-light border">Partner reply due by <strong>{{ $referral->feedback_due_at->format('d M Y H:i') }}</strong> ({{ $referral->feedback_due_at->diffForHumans() }}).</div>
    @endif
    @if($capacity['full'] && $referral->status === \App\Enums\ReferralStatus::Pending)
        <div class="alert alert-warning">This service had reached its daily capacity ({{ $capacity['today'] }}/{{ $capacity['capacity'] }}) on the day of the referral – expect a delay.</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Person and reason</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-4">Person</dt><dd class="col-8">{{ $referral->person_name }}@if($referral->person_age) ({{ $referral->person_age }}@if($referral->person_sex), {{ $referral->person_sex }}@endif)@endif</dd>
                        <dt class="col-4">Household</dt><dd class="col-8">@if($referral->household)<a href="{{ route('households.show', $referral->household) }}">{{ $referral->household->code }}</a> · {{ $referral->household->head_name }}@else—@endif</dd>
                        <dt class="col-4">Block</dt><dd class="col-8">{{ $referral->block?->display_name ?? '—' }}</dd>
                        <dt class="col-4">Contact</dt><dd class="col-8">{{ $referral->contact ?? '—' }}</dd>
                        <dt class="col-4">Reason</dt><dd class="col-8">{{ $referral->reason }}</dd>
                        <dt class="col-4">Consent</dt><dd class="col-8"><span class="text-success">Recorded</span> {{ $referral->consent_recorded_at?->format('d M Y H:i') }}</dd>
                        <dt class="col-4">Referred</dt><dd class="col-8">{{ $referral->referred_at->format('d M Y H:i') }} by {{ $referral->referredBy->name }}</dd>
                        @if($grievance)<dt class="col-4">From grievance</dt><dd class="col-8"><a href="{{ route('grievances.show', $grievance) }}">{{ $grievance->code }}</a> · {{ $grievance->subject }}</dd>@endif
                        @if($referral->partner_feedback)<dt class="col-4">Partner reply</dt><dd class="col-8">{{ $referral->partner_feedback }} <span class="text-muted">({{ $referral->answered_at?->format('d M Y') }})</span></dd>@endif
                        @if($referral->outcome)<dt class="col-4">Outcome</dt><dd class="col-8">{{ $referral->outcome }} <span class="text-muted">({{ $referral->closed_at?->format('d M Y') }}, {{ $referral->closedBy?->name }})</span></dd>@endif
                    </dl>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Service</div>
                <div class="card-body small">
                    <div><a href="{{ route('partners.services.show', $referral->service) }}" class="fw-semibold">{{ $referral->service->name }}</a> · {{ $referral->service->partner->name }}</div>
                    <div class="text-muted">{{ $referral->service->location ?? '' }}{{ $referral->service->opening_hours ? ' · '.$referral->service->opening_hours : '' }}</div>
                    <div class="mt-1">Focal point: {{ $referral->service->partner->focal_name ?? '—' }} {{ $referral->service->partner->focal_phone ?? '' }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Trail</div>
                <ul class="list-group list-group-flush">
                    @foreach($referral->events as $e)
                        <li class="list-group-item small">
                            <div class="d-flex justify-content-between">
                                <div><span class="badge {{ $e->badgeClass() }}">{{ ucfirst($e->type) }}</span> {{ $e->note }}</div>
                                <span class="text-muted text-nowrap ms-2">{{ $e->created_at->format('d M Y H:i') }}</span>
                            </div>
                            <div class="text-muted">by {{ $e->user?->name ?? 'ReliefGrid' }}</div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    @can('act', $referral)
        <x-modal-form id="decideModal" title="Partner reply" :action="route('referrals.decide', $referral)" submit="Record">
            <div class="mb-3">
                <div class="form-check"><input class="form-check-input" type="radio" name="decision" id="decision_accepted" value="accepted" checked><label class="form-check-label" for="decision_accepted">Accepted – the partner will take the person</label></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="decision" id="decision_declined" value="declined"><label class="form-check-label" for="decision_declined">Declined</label></div>
            </div>
            <label for="feedback" class="form-label">What the partner said</label>
            <textarea id="feedback" name="feedback" rows="3" class="form-control" maxlength="2000" placeholder="e.g. Appointment on Tuesday 10:00 at the clinic"></textarea>
        </x-modal-form>
        <x-modal-form id="startModal" title="Service started" :action="route('referrals.start', $referral)" submit="Record">
            <textarea name="note" rows="3" class="form-control" maxlength="2000" placeholder="e.g. First consultation attended on 10 Dec"></textarea>
        </x-modal-form>
        <x-modal-form id="completeModal" title="Complete the referral" :action="route('referrals.complete', $referral)" submit="Complete" submitClass="btn-success">
            <label for="outcome" class="form-label required">Outcome</label>
            <textarea id="outcome" name="outcome" rows="3" class="form-control" required minlength="5" maxlength="3000" placeholder="e.g. Treated and discharged; follow-up in two weeks"></textarea>
        </x-modal-form>
        <x-modal-form id="noteModal" title="Add a note" :action="route('referrals.notes', $referral)" submit="Add">
            <textarea name="note" rows="3" class="form-control" required minlength="3" maxlength="2000"></textarea>
        </x-modal-form>
    @endcan
    @can('close', $referral)
        <x-modal-form id="closeModal" title="Close without the service" :action="route('referrals.close', $referral)" submit="Close referral" submitClass="btn-outline-danger">
            <label for="reason" class="form-label required">Why</label>
            <textarea id="reason" name="reason" rows="3" class="form-control" required minlength="5" maxlength="3000" placeholder="e.g. Family moved to Camp 7; person declined the service"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
