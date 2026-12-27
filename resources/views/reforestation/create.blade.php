<x-app-layout :title="$plot ? 'Edit '.$plot->code : 'Register a plot'">
    <x-slot name="header">
        <div>
            <h1>{{ $plot ? 'Edit plot '.$plot->code : 'Register a reforestation plot' }}</h1>
            <div class="text-muted small">A plot is a slope, woodlot or garden cluster that will be planted and surveyed as one unit.</div>
        </div>
        <a href="{{ $plot ? route('reforestation.show', $plot) : route('reforestation.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 820px">
        <form method="POST" action="{{ $plot ? route('reforestation.update', $plot) : route('reforestation.store') }}" class="card-body">
            @csrf
            @if($plot)
                @method('PUT')
            @endif
            <div class="row g-3">
                <div class="col-md-8">
                    <label for="name" class="form-label required">Plot name</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $plot?->name) }}" required maxlength="120" placeholder="Slope above shelter row C" autofocus>
                    <x-input-error for="name" />
                </div>
                <div class="col-md-4">
                    <label for="block_id" class="form-label required">Block</label>
                    <select id="block_id" name="block_id" class="form-select" required>
                        <option value="">Choose…</option>
                        @foreach($blocks as $b)<option value="{{ $b->id }}" @selected(old('block_id', $plot?->block_id) == $b->id)>{{ $b->display_name }}</option>@endforeach
                    </select>
                    <x-input-error for="block_id" />
                </div>
                <div class="col-md-4">
                    <label for="purpose" class="form-label required">Purpose</label>
                    <select id="purpose" name="purpose" class="form-select" required>
                        @foreach($purposes as $k => $label)<option value="{{ $k }}" @selected(old('purpose', $plot?->purpose) === $k)>{{ $label }}</option>@endforeach
                    </select>
                    <x-input-error for="purpose" />
                </div>
                <div class="col-md-4">
                    <label for="area_ha" class="form-label required">Area (hectares)</label>
                    <input id="area_ha" type="number" step="0.01" min="0.01" name="area_ha" class="form-control" value="{{ old('area_ha', $plot?->area_ha) }}" required>
                    <div class="form-text">About {{ config('reforestation.seedlings_per_hectare') }} seedlings per hectare at the usual spacing.</div>
                    <x-input-error for="area_ha" />
                </div>
                <div class="col-md-4">
                    <label for="target_seedlings" class="form-label">Target seedlings</label>
                    <input id="target_seedlings" type="number" min="1" name="target_seedlings" class="form-control" value="{{ old('target_seedlings', $plot?->target_seedlings) }}">
                    <x-input-error for="target_seedlings" />
                </div>
                <div class="col-md-3">
                    <label for="latitude" class="form-label">Latitude</label>
                    <input id="latitude" type="number" step="0.0000001" name="latitude" class="form-control" value="{{ old('latitude', $plot?->latitude) }}">
                    <x-input-error for="latitude" />
                </div>
                <div class="col-md-3">
                    <label for="longitude" class="form-label">Longitude</label>
                    <input id="longitude" type="number" step="0.0000001" name="longitude" class="form-control" value="{{ old('longitude', $plot?->longitude) }}">
                    <x-input-error for="longitude" />
                </div>
                <div class="col-md-6">
                    <label for="managed_by" class="form-label">Managed by</label>
                    <input id="managed_by" name="managed_by" class="form-control" value="{{ old('managed_by', $plot?->managed_by) }}" maxlength="120" placeholder="Block committee, nursery group…">
                </div>
                @if($partners->isNotEmpty())
                    <div class="col-md-6">
                        <label for="partner_id" class="form-label">Partner organisation</label>
                        <select id="partner_id" name="partner_id" class="form-select">
                            <option value="">None</option>
                            @foreach($partners as $partner)<option value="{{ $partner->id }}" @selected(old('partner_id', $plot?->partner_id) == $partner->id)>{{ $partner->name }}</option>@endforeach
                        </select>
                        <div class="form-text">From the partner directory (Feature 8).</div>
                        <x-input-error for="partner_id" />
                    </div>
                @endif
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="2000">{{ old('notes', $plot?->notes) }}</textarea>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">{{ $plot ? 'Save changes' : 'Register plot' }}</button>
                <a href="{{ $plot ? route('reforestation.show', $plot) : route('reforestation.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
