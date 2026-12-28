{{-- Feature 13 – the grading checklist (shared by the create form and the draft edit form) --}}
@php($c = $checklist ?? [])
<div class="row g-3">
    <div class="col-md-6">
        <label for="roof_damage_pct" class="form-label required">Roof damaged (%)</label>
        <input id="roof_damage_pct" type="number" name="roof_damage_pct" class="form-control" value="{{ old('roof_damage_pct', $c['roof_damage_pct'] ?? 0) }}" min="0" max="100" required>
        <div class="form-text">Share of the roof that is torn, missing or no longer keeps rain out.</div>
    </div>
    <div class="col-md-6">
        <label for="wall_damage_pct" class="form-label required">Walls damaged (%)</label>
        <input id="wall_damage_pct" type="number" name="wall_damage_pct" class="form-control" value="{{ old('wall_damage_pct', $c['wall_damage_pct'] ?? 0) }}" min="0" max="100" required>
        <div class="form-text">Share of the walls and frame that are broken, bent or missing.</div>
    </div>
    <div class="col-md-3">
        <label for="floor" class="form-label required">Floor</label>
        <select id="floor" name="floor" class="form-select" required>@foreach($floors as $v => $l)<option value="{{ $v }}" @selected(old('floor', $c['floor'] ?? 'intact') === $v)>{{ $l }}</option>@endforeach</select>
    </div>
    <div class="col-md-3">
        <label for="structure" class="form-label required">Structure</label>
        <select id="structure" name="structure" class="form-select" required>@foreach($structures as $v => $l)<option value="{{ $v }}" @selected(old('structure', $c['structure'] ?? 'stable') === $v)>{{ $l }}</option>@endforeach</select>
    </div>
    <div class="col-md-3">
        <label for="water" class="form-label required">Water</label>
        <select id="water" name="water" class="form-select" required>@foreach($waters as $v => $l)<option value="{{ $v }}" @selected(old('water', $c['water'] ?? 'dry') === $v)>{{ $l }}</option>@endforeach</select>
    </div>
    <div class="col-md-3">
        <label for="exposure" class="form-label required">Hazard exposure</label>
        <select id="exposure" name="exposure" class="form-select" required>@foreach($exposures as $v => $l)<option value="{{ $v }}" @selected(old('exposure', $c['exposure'] ?? 'none') === $v)>{{ $l }}</option>@endforeach</select>
    </div>
</div>
