<x-app-layout title="Enrol a household">
    <x-slot name="header">
        <div>
            <h1>Enrol a household in the LPG programme</h1>
            <div class="text-muted small">The household receives the starter kit today; the refill interval is set from its size.</div>
        </div>
        <a href="{{ route('fuel.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 820px">
        <form method="POST" action="{{ route('fuel.store') }}" class="card-body">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="household_code" class="form-label required">Household code</label>
                    <input id="household_code" name="household_code" class="form-control" value="{{ old('household_code', $household?->code) }}" required maxlength="20" placeholder="HH-000012" autofocus>
                    <x-input-error for="household_code" />
                </div>
                <div class="col-md-4">
                    <label for="cylinder_serial" class="form-label">Cylinder serial</label>
                    <input id="cylinder_serial" name="cylinder_serial" class="form-control" value="{{ old('cylinder_serial') }}" maxlength="40" placeholder="on the cylinder collar">
                </div>
                <div class="col-md-4">
                    <label for="stove_serial" class="form-label">Stove serial</label>
                    <input id="stove_serial" name="stove_serial" class="form-control" value="{{ old('stove_serial') }}" maxlength="40">
                </div>
                <div class="col-md-6">
                    <label for="warehouse_id" class="form-label">Cylinder issued from</label>
                    <select id="warehouse_id" name="warehouse_id" class="form-select">
                        <option value="">Not from the stock ledger</option>
                        @foreach($stock as $row)<option value="{{ $row['warehouse']->id }}" @selected(old('warehouse_id') == $row['warehouse']->id) @disabled($row['balance'] < 1)>{{ $row['warehouse']->code }} – {{ $row['warehouse']->name }} ({{ (int) $row['balance'] }} LPG in stock)</option>@endforeach
                    </select>
                    <div class="form-text">Choosing a warehouse issues one LPG cylinder from its stock (Feature 5 ledger).</div>
                    <x-input-error for="warehouse_id" />
                </div>
                <div class="col-md-6">
                    <label for="enrolled_at" class="form-label">Enrolled at</label>
                    <input id="enrolled_at" type="datetime-local" name="enrolled_at" class="form-control" value="{{ old('enrolled_at') }}" max="{{ now()->format('Y-m-d\TH:i') }}">
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="alert alert-light border small mt-3 mb-0"><strong>Starter kit handed over:</strong> {{ implode(', ', $kit) }}. Refill interval: {{ collect(config('fuel.refill_intervals'))->map(fn ($b) => 'up to '.$b['max_size'].' members → '.$b['days'].' days')->implode('; ') }}.</div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">Enrol and hand over the kit</button>
                <a href="{{ route('fuel.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
