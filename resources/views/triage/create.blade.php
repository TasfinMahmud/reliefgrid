<x-app-layout title="Log complaints">
    <x-slot name="header">
        <div>
            <h1>Log complaint(s)</h1>
            <div class="text-muted small">Type one complaint as the complainant said it (Bangla or English), or paste a batch of SMS lines. Each one is analysed as soon as it is saved.</div>
        </div>
        <a href="{{ route('triage.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 900px" x-data="{ mode: '{{ old('mode', 'single') }}' }">
        <form method="POST" action="{{ route('triage.store') }}" class="card-body">
            @csrf
            <input type="hidden" name="mode" :value="mode">
            <div class="btn-group mb-3" role="group">
                <button type="button" class="btn btn-sm" :class="mode === 'single' ? 'btn-rg' : 'btn-outline-secondary'" @click="mode = 'single'">One complaint</button>
                <button type="button" class="btn btn-sm" :class="mode === 'batch' ? 'btn-rg' : 'btn-outline-secondary'" @click="mode = 'batch'">Paste a batch (one per line)</button>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="channel" class="form-label required">Received via</label>
                    <select id="channel" name="channel" class="form-select" required>
                        @foreach($channels as $v => $l)<option value="{{ $v }}" @selected(old('channel', 'sms') === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <template x-if="mode === 'single'">
                    <div class="row g-3 m-0 p-0">
                        <div class="col-md-4">
                            <label for="sender" class="form-label">Phone / sender</label>
                            <input id="sender" name="sender" class="form-control" value="{{ old('sender') }}" maxlength="60" placeholder="01XXXXXXXXX or empty if anonymous">
                        </div>
                        <div class="col-md-4">
                            <label for="received_at" class="form-label">Received at</label>
                            <input id="received_at" type="datetime-local" name="received_at" class="form-control" value="{{ old('received_at') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
                        </div>
                        <div class="col-12">
                            <label for="raw_text" class="form-label required">What the complainant said</label>
                            <textarea id="raw_text" name="raw_text" rows="4" class="form-control" minlength="5" maxlength="5000" placeholder="e.g. গত সপ্তাহে চাল পাইনি, আমার নাম তালিকায় নেই / We did not get rice last week, my name is not on the list">{{ old('raw_text') }}</textarea>
                            <x-input-error for="raw_text" />
                        </div>
                    </div>
                </template>
                <template x-if="mode === 'batch'">
                    <div class="col-12">
                        <label for="batch" class="form-label required">One complaint per line</label>
                        <textarea id="batch" name="batch" rows="10" class="form-control font-monospace small" maxlength="50000" placeholder="01711000001: পানির কল তিন দিন ধরে নষ্ট B-03&#10;01711000002: volunteer asked 200 taka for the card&#10;The latrine in Lower Valley is full and smells">{{ old('batch') }}</textarea>
                        <div class="form-text">Start a line with the phone number and a colon to record the sender ("01711000001: text").</div>
                        <x-input-error for="batch" />
                    </div>
                </template>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">Log and triage</button>
                <a href="{{ route('triage.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
