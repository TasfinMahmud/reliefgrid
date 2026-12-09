<x-app-layout title="Refer someone">
    <x-slot name="header">
        <div>
            <h1>Refer someone to a partner service</h1>
            <div class="text-muted small">Choose the service, say why, and record that the person agreed to their details being shared with the partner.</div>
        </div>
        <a href="{{ route('referrals.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    @if($grievance)
        <div class="alert alert-light border small">From grievance <a href="{{ route('grievances.show', $grievance) }}">{{ $grievance->code }}</a>: {{ $grievance->subject }}</div>
    @endif

    <div class="card shadow-sm" style="max-width: 900px">
        <form method="POST" action="{{ route('referrals.store') }}" class="card-body">
            @csrf
            @if($grievance)<input type="hidden" name="grievance_id" value="{{ $grievance->id }}">@endif
            <div class="row g-3">
                <div class="col-12">
                    <label for="partner_service_id" class="form-label required">Service</label>
                    <select id="partner_service_id" name="partner_service_id" class="form-select" required>
                        <option value="">Choose a service…</option>
                        @foreach($services as $s)
                            @php($cap = $capacity($s))
                            <option value="{{ $s->id }}" @selected((string) $selectedService === (string) $s->id)>
                                {{ $s->category->label() }} · {{ $s->name }} ({{ $s->partner->name }}) · blocks {{ $s->blocks->pluck('code')->implode(', ') }}{{ $s->referral_required ? ' · referral required' : '' }}{{ $cap['capacity'] ? ' · today '.$cap['today'].'/'.$cap['capacity'] : '' }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Only services accepting people today are listed. "today 25/25" means the service is full for today – the referral is still sent but expect a wait.</div>
                    <x-input-error for="partner_service_id" />
                </div>

                <div class="col-md-4">
                    <label for="household_code" class="form-label">Household code</label>
                    <input id="household_code" name="household_code" class="form-control" value="{{ old('household_code', $household?->code) }}" maxlength="20" placeholder="HH-000012">
                    <x-input-error for="household_code" />
                </div>
                <div class="col-md-5">
                    <label for="person_name" class="form-label required">Person referred</label>
                    <input id="person_name" name="person_name" class="form-control" value="{{ old('person_name', $household?->head_name ?? $grievance?->complainant_name) }}" required minlength="2" maxlength="120">
                </div>
                <div class="col-md-3">
                    <label for="block_id" class="form-label">Block</label>
                    <select id="block_id" name="block_id" class="form-select">
                        <option value="">—</option>
                        @foreach($blocks as $b)<option value="{{ $b->id }}" @selected((string) $blockId === (string) $b->id)>{{ $b->display_name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="person_age" class="form-label">Age</label>
                    <input id="person_age" type="number" name="person_age" class="form-control" value="{{ old('person_age') }}" min="0" max="120">
                </div>
                <div class="col-md-3">
                    <label for="person_sex" class="form-label">Sex</label>
                    <select id="person_sex" name="person_sex" class="form-select">
                        <option value="">—</option>
                        @foreach(['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $v => $l)<option value="{{ $v }}" @selected(old('person_sex') === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="contact" class="form-label">Contact</label>
                    <input id="contact" name="contact" class="form-control" value="{{ old('contact', $household?->phone ?? $grievance?->complainant_contact) }}" maxlength="60">
                </div>
                <div class="col-md-3">
                    <label for="urgency" class="form-label required">Urgency</label>
                    <select id="urgency" name="urgency" class="form-select" required>
                        @foreach($urgencies as $u)<option value="{{ $u->value }}" @selected(old('urgency', 'routine') === $u->value)>{{ $u->label() }} – reply within {{ $u->feedbackDays() }} day(s)</option>@endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label for="reason" class="form-label required">Why this person is referred</label>
                    <textarea id="reason" name="reason" rows="3" class="form-control" required minlength="10" maxlength="3000" placeholder="What the partner needs to know to help">{{ old('reason', $grievance?->description) }}</textarea>
                </div>
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="consent_given" value="0">
                    <input id="consent_given" type="checkbox" name="consent_given" value="1" class="form-check-input" @checked(old('consent_given'))>
                    <label for="consent_given" class="form-check-label required">The person agreed that their name, contact and reason may be shared with the partner</label>
                    <x-input-error for="consent_given" />
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">Send referral</button>
                <a href="{{ route('referrals.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
