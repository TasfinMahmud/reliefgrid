<x-app-layout title="Register grievance">
    <x-slot name="header">
        <h1>Register a grievance</h1>
        <a href="{{ route('grievances.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 900px">
        <form method="POST" action="{{ route('grievances.store') }}" class="card-body" x-data="{ anonymous: {{ old('anonymous') ? 'true' : 'false' }} }">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="channel" class="form-label required">Received via</label>
                    <select id="channel" name="channel" class="form-select" required>
                        @foreach(\App\Models\Grievance::CHANNELS as $v => $l)
                            <option value="{{ $v }}" @selected(old('channel') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="language" class="form-label required">Language</label>
                    <select id="language" name="language" class="form-select" required>
                        @foreach(\App\Models\Grievance::LANGUAGES as $v => $l)
                            <option value="{{ $v }}" @selected(old('language', 'bn') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="received_at" class="form-label">Received at</label>
                    <input id="received_at" type="datetime-local" name="received_at" class="form-control" value="{{ old('received_at') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
                    <div class="form-text">Leave empty for now. The deadline starts here.</div>
                </div>

                <div class="col-md-6">
                    <label for="category" class="form-label required">Category</label>
                    <select id="category" name="category" class="form-select" required>
                        @foreach($categories as $v => $l)
                            <option value="{{ $v }}" @selected(old('category') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Staff conduct and safety cases are visible only to management, the receiver and the assigned officer.</div>
                </div>
                <div class="col-md-6">
                    <label for="urgency" class="form-label required">Urgency</label>
                    <select id="urgency" name="urgency" class="form-select" required>
                        @foreach($urgencies as $u)
                            <option value="{{ $u->value }}" @selected(old('urgency', 'normal') === $u->value)>{{ $u->label() }} – response within {{ $u->slaLabel() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12">
                    <label for="subject" class="form-label required">Subject</label>
                    <input id="subject" name="subject" class="form-control" value="{{ old('subject') }}" required minlength="5" maxlength="150">
                </div>
                <div class="col-12">
                    <label for="description" class="form-label required">What the complainant said</label>
                    <textarea id="description" name="description" rows="4" class="form-control" required minlength="10" maxlength="5000">{{ old('description') }}</textarea>
                </div>

                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="anonymous" value="0">
                    <input id="anonymous" type="checkbox" name="anonymous" value="1" class="form-check-input" x-model="anonymous">
                    <label for="anonymous" class="form-check-label">Anonymous complaint (no name, contact or household is stored)</label>
                </div>
                <template x-if="!anonymous">
                    <div class="row g-3 m-0 p-0">
                        <div class="col-md-4">
                            <label for="household_code" class="form-label">Household code</label>
                            <input id="household_code" name="household_code" class="form-control" value="{{ old('household_code', $household?->code) }}" maxlength="20" placeholder="HH-000012">
                        </div>
                        <div class="col-md-4">
                            <label for="complainant_name" class="form-label">Complainant name</label>
                            <input id="complainant_name" name="complainant_name" class="form-control" value="{{ old('complainant_name', $household?->head_name) }}" maxlength="120">
                        </div>
                        <div class="col-md-4">
                            <label for="complainant_contact" class="form-label">Contact for the response</label>
                            <input id="complainant_contact" name="complainant_contact" class="form-control" value="{{ old('complainant_contact', $household?->phone) }}" maxlength="60">
                        </div>
                    </div>
                </template>
                <div class="col-md-6">
                    <label for="block_id" class="form-label">Block</label>
                    <select id="block_id" name="block_id" class="form-select">
                        <option value="">— (taken from the household if given)</option>
                        @foreach($blocks as $b)
                            <option value="{{ $b->id }}" @selected(old('block_id') == $b->id)>{{ $b->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                @if($officers->isNotEmpty())
                    <div class="col-md-6">
                        <label for="assigned_to" class="form-label">Assign to officer</label>
                        <select id="assigned_to" name="assigned_to" class="form-select">
                            <option value="">Assign later</option>
                            @foreach($officers as $o)
                                <option value="{{ $o->id }}" @selected(old('assigned_to') == $o->id)>{{ $o->name }} ({{ $o->roleLabel() }})</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
            <div class="mt-4"><button class="btn btn-rg">Register grievance</button></div>
        </form>
    </div>
</x-app-layout>
