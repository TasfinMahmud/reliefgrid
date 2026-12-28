@php($rec = $assessment->recommendation())
<x-app-layout :title="$assessment->code">
    <x-slot name="header">
        <div>
            <h1>{{ $assessment->code }} <x-badge :status="$assessment->grade" class="align-middle fs-6" /> @if($assessment->isFinal())<span class="badge bg-dark align-middle fs-6">Final</span>@else<span class="badge bg-light text-dark border align-middle fs-6">Draft</span>@endif</h1>
            <div class="text-muted small">{{ $assessment->block->display_name }}{{ $assessment->shelter_number ? ' · shelter '.$assessment->shelter_number : '' }}@if($assessment->household) · <a href="{{ route('households.show', $assessment->household) }}">{{ $assessment->household->code }}</a> {{ $assessment->household->head_name }}@endif · {{ $assessment->causeLabel() }}{{ $assessment->damaged_on ? ' on '.$assessment->damaged_on->format('d M Y') : '' }} · assessed {{ $assessment->assessed_at->format('d M Y H:i') }} by {{ $assessment->assessor->name }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('finalise', $assessment)
                <x-confirm-form :action="route('damage.finalise', $assessment)" confirm="Finalise this assessment? It becomes read-only{{ $assessment->repairRequest ? ' and sets the severity of repair request '.$assessment->repairRequest->code : '' }}.">
                    <button class="btn btn-rg btn-sm">Finalise</button>
                </x-confirm-form>
            @endcan
            @if($assessment->repairRequest)
                <a href="{{ route('repairs.show', $assessment->repairRequest) }}" class="btn btn-outline-secondary btn-sm">Repair {{ $assessment->repairRequest->code }}</a>
            @endif
            <a href="{{ route('damage.index') }}" class="btn btn-outline-secondary btn-sm">All assessments</a>
        </div>
    </x-slot>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-4">
                <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">Photos ({{ $assessment->photos->count() }})</span>
                    @can('update', $assessment)<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#photosModal">Add photos</button>@endcan</div>
                <div class="card-body">
                    <div class="row g-2">
                        @forelse($assessment->photos as $photo)
                            <div class="col-6 col-md-4">
                                <a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Damage photo" class="rounded border w-100" style="height: 150px; object-fit: cover"></a>
                                <div class="small text-muted mt-1">
                                    {{ $photo->caption ?: $photo->original_name }}
                                    @if($photo->hasLocation())<br><a href="{{ $photo->mapUrl() }}" target="_blank" rel="noopener">{{ number_format($photo->latitude, 5) }}, {{ number_format($photo->longitude, 5) }}</a> (photo GPS) @else <br>no GPS in photo @endif
                                    @if($photo->features)<br>brightness {{ $photo->features['brightness'] ?? '—' }}@if(isset($photo->features['damage_visible'])) · model: {{ $photo->features['damage_visible'] }}@endif @endif
                                </div>
                            </div>
                        @empty
                            <div class="col-12 text-muted">No photos yet – add at least one before finalising.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Checklist</div>
                @can('update', $assessment)
                    <form method="POST" action="{{ route('damage.update', $assessment) }}" class="card-body">
                        @csrf @method('PUT')
                        <div class="row g-3 mb-3">
                            <div class="col-md-4"><label for="cause" class="form-label required">Cause</label><select id="cause" name="cause" class="form-select">@foreach($causes as $v => $l)<option value="{{ $v }}" @selected(old('cause', $assessment->cause) === $v)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-md-4"><label for="damaged_on" class="form-label">Damaged on</label><input id="damaged_on" type="date" name="damaged_on" class="form-control" value="{{ old('damaged_on', $assessment->damaged_on?->toDateString()) }}" max="{{ now()->toDateString() }}"></div>
                            <div class="col-md-4"><label for="shelter_number" class="form-label">Shelter no.</label><input id="shelter_number" name="shelter_number" class="form-control" value="{{ old('shelter_number', $assessment->shelter_number) }}" maxlength="30"></div>
                        </div>
                        @include('damage.partials.checklist', ['checklist' => $assessment->checklist])
                        <div class="form-check ms-1 mt-3">
                            <input type="hidden" name="occupied" value="0">
                            <input id="occupied" type="checkbox" name="occupied" value="1" class="form-check-input" @checked(old('occupied', $assessment->occupied))>
                            <label for="occupied" class="form-check-label">The family is still living in the shelter</label>
                        </div>
                        <div class="mt-3"><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" class="form-control" maxlength="2000">{{ old('notes', $assessment->notes) }}</textarea></div>
                        <button class="btn btn-outline-primary btn-sm mt-3">Save and re-grade</button>
                    </form>
                @else
                    <div class="card-body">
                        <dl class="row mb-0 small">
                            <dt class="col-4">Roof damaged</dt><dd class="col-8">{{ $assessment->checklist['roof_damage_pct'] }}%</dd>
                            <dt class="col-4">Walls damaged</dt><dd class="col-8">{{ $assessment->checklist['wall_damage_pct'] }}%</dd>
                            <dt class="col-4">Floor</dt><dd class="col-8">{{ $floors[$assessment->checklist['floor']] ?? '—' }}</dd>
                            <dt class="col-4">Structure</dt><dd class="col-8">{{ $structures[$assessment->checklist['structure']] ?? '—' }}</dd>
                            <dt class="col-4">Water</dt><dd class="col-8">{{ $waters[$assessment->checklist['water']] ?? '—' }}</dd>
                            <dt class="col-4">Hazard exposure</dt><dd class="col-8">{{ $exposures[$assessment->checklist['exposure']] ?? '—' }}</dd>
                            <dt class="col-4">Occupied</dt><dd class="col-8">{{ $assessment->occupied ? 'Yes – family still living there' : 'No' }}</dd>
                            @if($assessment->notes)<dt class="col-4">Notes</dt><dd class="col-8">{{ $assessment->notes }}</dd>@endif
                        </dl>
                    </div>
                @endcan
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-4 border-{{ $assessment->grade->value === 'destroyed' ? 'danger' : ($assessment->grade->value === 'major' ? 'warning' : 'secondary') }}">
                <div class="card-header d-flex justify-content-between align-items-center"><span class="fw-semibold">Grade</span><span class="small text-muted">{{ $assessment->method === 'ml-service' ? 'checklist + photo model' : 'checklist' }}</span></div>
                <div class="card-body">
                    <div class="d-flex align-items-baseline gap-3 mb-2"><span class="display-6">{{ $assessment->score }}</span><span class="text-muted">/ 100</span><x-badge :status="$assessment->grade" class="fs-6" /></div>
                    <div class="progress mb-3" style="height: 10px"><div class="progress-bar {{ str_replace('text-dark', '', $assessment->grade->badgeClass()) }}" style="width: {{ (float) $assessment->score }}%"></div></div>
                    <table class="table table-sm mb-0 small">
                        @foreach($assessment->drivers as $d)
                            <tr><td class="text-muted">{{ $d['factor'] }}</td><td>{{ $d['value'] }}</td><td class="text-end fw-semibold">{{ $d['points'] >= 0 ? '+' : '' }}{{ $d['points'] }}</td></tr>
                        @endforeach
                    </table>
                    <div class="small text-muted mt-2">Destroyed ≥ {{ config('damage.grades.destroyed') }} · Major ≥ {{ config('damage.grades.major') }} · Moderate ≥ {{ config('damage.grades.moderate') }}</div>
                </div>
            </div>
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Recommended response</div>
                <div class="card-body small">
                    <div class="mb-2">{{ $rec['action'] }}</div>
                    <div><span class="text-muted">Material kit:</span> {{ $rec['kit'] }}</div>
                    @if($assessment->grade->value === 'destroyed' && $assessment->occupied)<div class="alert alert-danger py-2 mt-3 mb-0">The family is still living in a destroyed shelter – arrange relocation today.</div>@endif
                </div>
            </div>
            @if($assessment->repairRequest)
                <div class="card shadow-sm">
                    <div class="card-header fw-semibold">Linked repair request</div>
                    <div class="card-body small">
                        <a href="{{ route('repairs.show', $assessment->repairRequest) }}">{{ $assessment->repairRequest->code }}</a> · {{ $assessment->repairRequest->damageTypeLabel() }} · <x-badge :status="$assessment->repairRequest->status" /> · severity {{ $assessment->repairRequest->severityLabel() }}
                        @unless($assessment->isFinal())<div class="text-muted mt-1">Finalising sets the request's severity to {{ ucfirst(config('damage.repair_severity')[$assessment->grade->value]) }}.</div>@endunless
                    </div>
                </div>
            @endif
        </div>
    </div>

    @can('update', $assessment)
        <x-modal-form id="photosModal" title="Add photos" :action="route('damage.photos', $assessment)" submit="Upload" enctype="multipart/form-data">
            <input type="file" name="photos[]" class="form-control" accept="image/*" multiple required>
            <div class="form-text">Up to {{ config('damage.max_photos') }} photos in total.</div>
        </x-modal-form>
    @endcan
</x-app-layout>
