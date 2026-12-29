<x-app-layout :title="$plot->code">
    <x-slot name="header">
        <div>
            <h1>{{ $plot->code }} · {{ $plot->name }} <x-badge :status="$plot->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">
                {{ $plot->purposeLabel() }} · {{ $plot->area_ha }} ha · {{ $plot->block->display_name }}
                @if($plot->managed_by) · managed by {{ $plot->managed_by }} @endif
                @if($plot->partner()) · partner {{ $plot->partner()->name }} @endif
                · registered {{ $plot->created_at->format('d M Y') }} by {{ $plot->createdBy->name }}
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('record', $plot)
                @if($plot->status !== \App\Enums\PlotStatus::Closed)
                    <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#plantingModal">Record planting</button>
                    @if($plot->plantings->isNotEmpty())
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#surveyModal">Record survival survey</button>
                    @endif
                @endif
            @endcan
            @can('update', $plot)
                <a href="{{ route('reforestation.edit', $plot) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
            @endcan
            @can('manage', $plot)
                @if($plot->status === \App\Enums\PlotStatus::Closed)
                    <x-confirm-form :action="route('reforestation.reopen', $plot)" confirm="Reopen this plot?"><button class="btn btn-outline-success btn-sm">Reopen</button></x-confirm-form>
                @else
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#closeModal">Close plot</button>
                @endif
            @endcan
            <a href="{{ route('reforestation.index') }}" class="btn btn-outline-secondary btn-sm">All plots</a>
        </div>
    </x-slot>

    @if($plot->needsReplanting())
        <div class="alert alert-danger">Survival is {{ $plot->survivalPct() }}%, below the {{ config('reforestation.survival_threshold_pct') }}% threshold. Plan a replanting round for the gaps{{ $plot->latestSurvey()?->issues ? ' and deal with: '.implode(', ', $plot->latestSurvey()->issueLabels()) : '' }}.</div>
    @elseif($plot->surveyOverdue())
        <div class="alert alert-warning">No survival survey for more than {{ config('reforestation.survey_interval_days') }} days. Count a sample on the next visit.</div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Seedlings planted</div><div class="stat-value">{{ number_format($plot->seedlingsPlanted()) }}</div><div class="small text-muted">{{ $plot->target_seedlings ? 'target '.number_format($plot->target_seedlings).' ('.$plot->targetProgressPct().'%)' : 'about '.number_format($expected).' fit on '.$plot->area_ha.' ha' }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Survival</div><div class="stat-value {{ $plot->needsReplanting() ? 'text-danger' : '' }}">{{ $plot->survivalPct() !== null ? $plot->survivalPct().'%' : '—' }}</div><div class="small text-muted">{{ $plot->latestSurvey() ? 'surveyed '.$plot->latestSurvey()->surveyed_on->format('d M Y') : 'no survey yet' }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Estimated alive</div><div class="stat-value">{{ number_format($plot->seedlingsAlive()) }}</div><div class="small text-muted">planted × latest survival rate</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Block vegetation</div><div class="stat-value fs-4">{{ $vegetation ? (\App\Models\BlockRiskProfile::VEGETATION[$vegetation] ?? $vegetation) : '—' }}</div><div class="small text-muted">{{ $vegetation ? 'from the risk profile (Feature 15)' : 'no risk profile for this block' }}</div></div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Plantings</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Date</th><th>Species</th><th class="text-end">Seedlings</th><th>Source</th><th class="text-end">People</th><th>By</th></tr></thead>
                        <tbody>
                        @forelse($plot->plantings as $r)
                            <tr>
                                <td class="text-nowrap">{{ $r->planted_on->format('d M Y') }}</td>
                                <td>{{ $r->species }}@if($r->notes)<div class="small text-muted">{{ $r->notes }}</div>@endif</td>
                                <td class="text-end">{{ number_format($r->seedlings) }}</td>
                                <td class="small">{{ $r->source ?? '—' }}</td>
                                <td class="text-end">{{ $r->participants ?? '—' }}</td>
                                <td class="small">{{ $r->plantedBy->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">Nothing planted yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($plot->notes)
                <div class="card shadow-sm"><div class="card-header fw-semibold">Notes</div><div class="card-body small" style="white-space: pre-line">{{ $plot->notes }}</div></div>
            @endif
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Survival surveys</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Date</th><th class="text-end">Alive / sampled</th><th class="text-end">Survival</th><th class="text-end">Height</th><th>Issues</th><th>Action</th><th>By</th></tr></thead>
                        <tbody>
                        @forelse($plot->surveys as $s)
                            <tr class="{{ $s->isBelowThreshold() ? 'table-danger' : '' }}">
                                <td class="text-nowrap">{{ $s->surveyed_on->format('d M Y') }}</td>
                                <td class="text-end">{{ $s->alive }} / {{ $s->sampled }}</td>
                                <td class="text-end fw-semibold">{{ $s->survival_pct }}%</td>
                                <td class="text-end">{{ $s->avg_height_cm !== null ? $s->avg_height_cm.' cm' : '—' }}</td>
                                <td class="small">{{ $s->issues ? implode(', ', $s->issueLabels()) : '—' }}@if($s->notes)<div class="text-muted">{{ $s->notes }}</div>@endif</td>
                                <td class="small">{{ $s->actionLabel() }}</td>
                                <td class="small">{{ $s->surveyedBy->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-muted">No survey yet. Count a sample of seedlings a few months after planting.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer small text-muted">Survival = alive ÷ sampled. Below {{ config('reforestation.survival_threshold_pct') }}% the plot is flagged for replanting; {{ config('reforestation.good_survival_pct') }}% or more, {{ config('reforestation.establishment_days') }} days after the first planting, marks it established.</div>
            </div>
        </div>
    </div>

    @can('record', $plot)
        <x-modal-form id="plantingModal" title="Record a planting" :action="route('reforestation.planting', $plot)" submit="Record planting">
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label required" for="planted_on">Date</label><input id="planted_on" type="date" name="planted_on" class="form-control" value="{{ old('planted_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required><x-input-error for="planted_on" /></div>
                <div class="col-md-6"><label class="form-label required" for="seedlings">Seedlings</label><input id="seedlings" type="number" min="1" name="seedlings" class="form-control" value="{{ old('seedlings') }}" required><x-input-error for="seedlings" /></div>
                <div class="col-md-6"><label class="form-label required" for="species">Species</label><input id="species" name="species" class="form-control" value="{{ old('species') }}" maxlength="120" placeholder="Vetiver, Acacia, Mango…" required list="speciesList"><datalist id="speciesList">@foreach(['Vetiver grass', 'Acacia auriculiformis', 'Bamboo', 'Moringa', 'Mango', 'Jackfruit', 'Neem', 'Papaya', 'Guava'] as $sp)<option value="{{ $sp }}">@endforeach</datalist><x-input-error for="species" /></div>
                <div class="col-md-6"><label class="form-label" for="source">Nursery / source</label><input id="source" name="source" class="form-control" value="{{ old('source') }}" maxlength="120"></div>
                <div class="col-md-6"><label class="form-label" for="participants">People who planted</label><input id="participants" type="number" min="0" name="participants" class="form-control" value="{{ old('participants') }}"></div>
                <div class="col-12"><label class="form-label" for="planting_notes">Notes</label><input id="planting_notes" name="notes" class="form-control" value="{{ old('notes') }}" maxlength="500"></div>
            </div>
        </x-modal-form>

        <x-modal-form id="surveyModal" title="Record a survival survey" :action="route('reforestation.survey', $plot)" submit="Record survey">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label required" for="surveyed_on">Date</label><input id="surveyed_on" type="date" name="surveyed_on" class="form-control" value="{{ old('surveyed_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required><x-input-error for="surveyed_on" /></div>
                <div class="col-md-4"><label class="form-label required" for="sampled">Seedlings checked</label><input id="sampled" type="number" min="1" name="sampled" class="form-control" value="{{ old('sampled') }}" required><x-input-error for="sampled" /></div>
                <div class="col-md-4"><label class="form-label required" for="alive">Of which alive</label><input id="alive" type="number" min="0" name="alive" class="form-control" value="{{ old('alive') }}" required><x-input-error for="alive" /></div>
                <div class="col-md-4"><label class="form-label" for="avg_height_cm">Average height (cm)</label><input id="avg_height_cm" type="number" step="0.1" min="0" name="avg_height_cm" class="form-control" value="{{ old('avg_height_cm') }}"></div>
                <div class="col-md-8"><label class="form-label" for="action_needed">Action needed</label><select id="action_needed" name="action_needed" class="form-select">@foreach($actions as $k => $label)<option value="{{ $k }}" @selected(old('action_needed') === $k)>{{ $label }}</option>@endforeach</select><div class="form-text">Left as "no action", a survival rate below {{ config('reforestation.survival_threshold_pct') }}% is recorded as "replant" automatically.</div></div>
                <div class="col-12">
                    <div class="form-label">Issues seen</div>
                    <div class="d-flex flex-wrap gap-3">
                        @foreach($issues as $k => $label)
                            <div class="form-check"><input class="form-check-input" type="checkbox" name="issues[]" value="{{ $k }}" id="issue_{{ $k }}" @checked(in_array($k, (array) old('issues', []), true))><label class="form-check-label" for="issue_{{ $k }}">{{ $label }}</label></div>
                        @endforeach
                    </div>
                </div>
                <div class="col-12"><label class="form-label" for="survey_notes">Notes</label><input id="survey_notes" name="notes" class="form-control" value="{{ old('notes') }}" maxlength="500"></div>
            </div>
        </x-modal-form>
    @endcan

    @can('manage', $plot)
        <x-modal-form id="closeModal" title="Close this plot" :action="route('reforestation.close', $plot)" submit="Close plot" submitClass="btn-danger">
            <p class="small text-muted">Closing keeps the records but takes the plot out of the active totals (for example when the land is handed back or built on).</p>
            <label class="form-label" for="close_reason">Reason</label>
            <input id="close_reason" name="reason" class="form-control" maxlength="300">
        </x-modal-form>
    @endcan
</x-app-layout>
