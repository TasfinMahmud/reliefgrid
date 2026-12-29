<x-app-layout title="Grade a damaged shelter">
    <x-slot name="header">
        <div>
            <h1>Grade a damaged shelter</h1>
            <div class="text-muted small">Take photos of the damage, then answer what they show. The grade and the recommended kit are computed from your answers; the photos are the evidence.</div>
        </div>
        <a href="{{ route('damage.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    @if($repair)
        <div class="alert alert-light border small">Grading repair request <a href="{{ route('repairs.show', $repair) }}">{{ $repair->code }}</a> ({{ $repair->damageTypeLabel() }}, {{ $repair->household?->code }}). When the assessment is finalised the request's severity is set from the grade.</div>
    @endif

    <div class="card shadow-sm" style="max-width: 960px">
        <form method="POST" action="{{ route('damage.store') }}" class="card-body" enctype="multipart/form-data">
            @csrf
            @if($repair)<input type="hidden" name="shelter_repair_request_id" value="{{ $repair->id }}">@endif
            <h2 class="h6 text-uppercase text-muted">1 · Which shelter</h2>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label for="household_code" class="form-label">Household code</label>
                    <input id="household_code" name="household_code" class="form-control" value="{{ old('household_code', $household?->code) }}" maxlength="20" placeholder="HH-000012">
                    <x-input-error for="household_code" />
                </div>
                <div class="col-md-3">
                    <label for="block_id" class="form-label required">Block</label>
                    <select id="block_id" name="block_id" class="form-select" required>
                        <option value="">—</option>
                        @foreach($blocks as $b)<option value="{{ $b->id }}" @selected((string) $blockId === (string) $b->id)>{{ $b->display_name }}</option>@endforeach
                    </select>
                    <x-input-error for="block_id" />
                </div>
                <div class="col-md-2">
                    <label for="shelter_number" class="form-label">Shelter no.</label>
                    <input id="shelter_number" name="shelter_number" class="form-control" value="{{ old('shelter_number', $household?->shelter_number) }}" maxlength="30">
                </div>
                <div class="col-md-2">
                    <label for="cause" class="form-label required">Cause</label>
                    <select id="cause" name="cause" class="form-select" required>@foreach($causes as $v => $l)<option value="{{ $v }}" @selected(old('cause', 'storm') === $v)>{{ $l }}</option>@endforeach</select>
                </div>
                <div class="col-md-2">
                    <label for="damaged_on" class="form-label">Damaged on</label>
                    <input id="damaged_on" type="date" name="damaged_on" class="form-control" value="{{ old('damaged_on') }}" max="{{ now()->toDateString() }}">
                </div>
            </div>

            <h2 class="h6 text-uppercase text-muted">2 · Photos of the damage</h2>
            <div class="mb-4">
                <input type="file" name="photos[]" aria-label="Photos of the damage" class="form-control" accept="image/*" multiple required capture="environment">
                <div class="form-text">1 to {{ config('damage.max_photos') }} photos (roof, walls, inside, surroundings). Photos taken with the phone camera carry their GPS position.</div>
                <x-input-error for="photos" /><x-input-error for="photos.0" />
            </div>

            <h2 class="h6 text-uppercase text-muted">3 · What the photos show</h2>
            @include('damage.partials.checklist', ['checklist' => []])
            <div class="row g-3 mt-1">
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="occupied" value="0">
                    <input id="occupied" type="checkbox" name="occupied" value="1" class="form-check-input" @checked(old('occupied', true))>
                    <label for="occupied" class="form-check-label">The family is still living in the shelter</label>
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="2000">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">Save and grade</button>
                <a href="{{ route('damage.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
