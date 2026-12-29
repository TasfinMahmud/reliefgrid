<x-app-layout title="Damage assessments">
    <x-slot name="header">
        <div>
            <h1>Shelter damage assessments</h1>
            <div class="text-muted small">Every damaged shelter graded from photos and a checklist: minor, moderate, major or destroyed, with the recommended response and material kit.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('create', \App\Models\DamageAssessment::class)
                <a href="{{ route('damage.create') }}" class="btn btn-rg btn-sm">Grade a damaged shelter</a>
            @endcan
            <a href="{{ route('repairs.index') }}" class="btn btn-outline-secondary btn-sm">Repair requests</a>
        </div>
    </x-slot>

    <div class="row g-3 mb-3">
        @foreach(array_reverse($grades) as $g)
            <div class="col-6 col-lg-3"><a href="{{ route('damage.index', ['grade' => $g->value, 'status' => 'final']) }}" class="text-decoration-none text-dark"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label"><span class="badge {{ $g->badgeClass() }}">{{ $g->label() }}</span></div><div class="stat-value">{{ $counts[$g->value] }}</div><div class="small text-muted">final assessments{{ $loop->first && $drafts ? " · {$drafts} draft(s)" : '' }}</div></div></div></a></div>
        @endforeach
    </div>

    @if($byBlock->isNotEmpty())
        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">By block</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light"><tr><th>Block</th><th>Worst grade</th>@foreach(array_reverse($grades) as $g)<th class="text-end">{{ $g->label() }}</th>@endforeach<th class="text-end">Total</th></tr></thead>
                    <tbody>
                    @foreach($byBlock as $row)
                        <tr>
                            <td><a href="{{ route('damage.index', ['block' => $row['block']->id]) }}" class="fw-semibold">{{ $row['block']->code }}</a> <span class="small text-muted">{{ $row['block']->name }}</span></td>
                            <td>@if($row['worst'])<x-badge :status="$row['worst']" />@endif</td>
                            @foreach(array_reverse($grades) as $g)<td class="text-end">{{ $row['counts'][$g->value] ?: '—' }}</td>@endforeach
                            <td class="text-end fw-semibold">{{ $row['total'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-3"><select aria-label="Grade" name="grade" class="form-select"><option value="">Any grade</option>@foreach($grades as $g)<option value="{{ $g->value }}" @selected(request('grade') === $g->value)>{{ $g->label() }}</option>@endforeach</select></div>
        <div class="col-md-3"><select aria-label="Block" name="block" class="form-select"><option value="">Any block</option>@foreach($blocks as $b)<option value="{{ $b->id }}" @selected(request('block') == $b->id)>{{ $b->display_name }}</option>@endforeach</select></div>
        <div class="col-md-3"><select aria-label="Status" name="status" class="form-select"><option value="">Draft and final</option><option value="draft" @selected(request('status') === 'draft')>Draft</option><option value="final" @selected(request('status') === 'final')>Final</option></select></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Assessment</th><th>Shelter</th><th>Cause</th><th>Grade</th><th class="text-end">Score</th><th>Photos</th><th>Recommended</th><th>Assessed</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($assessments as $a)
                    <tr>
                        <td><a href="{{ route('damage.show', $a) }}" class="fw-semibold">{{ $a->code }}</a>@if($a->repairRequest)<div class="small text-muted">repair {{ $a->repairRequest->code }}</div>@endif</td>
                        <td>{{ $a->block->code }}{{ $a->shelter_number ? ' · '.$a->shelter_number : '' }}<div class="small text-muted">{{ $a->household?->code }} {{ $a->household?->head_name }}</div></td>
                        <td class="small">{{ $a->causeLabel() }}</td>
                        <td><x-badge :status="$a->grade" /></td>
                        <td class="text-end">{{ $a->score }}</td>
                        <td>
                            @foreach($a->photos->take(3) as $photo)<a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Photo {{ $loop->iteration }} of {{ $a->code }}" class="rounded border" style="width:36px;height:28px;object-fit:cover"></a>@endforeach
                            @if($a->photos->count() > 3)<span class="small text-muted">+{{ $a->photos->count() - 3 }}</span>@endif
                        </td>
                        <td class="small" style="max-width: 260px">{{ $a->recommendation()['action'] }}</td>
                        <td class="small text-muted text-nowrap">{{ $a->assessed_at->format('d M Y') }}<div>{{ $a->assessor->name }}</div></td>
                        <td>@if($a->isFinal())<span class="badge bg-dark">Final</span>@else<span class="badge bg-light text-dark border">Draft</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No assessments match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($assessments->hasPages())<div class="card-footer">{{ $assessments->links() }}</div>@endif
    </div>
</x-app-layout>
