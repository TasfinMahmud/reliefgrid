<x-app-layout :title="$session->code">
    <x-slot name="header">
        <div>
            <h1>{{ $session->code }} <x-badge :status="$session->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">
                {{ $session->point->display_name }} · {{ $session->session_date->format('d M Y') }} · {{ $session->cycle->name }} · stock from {{ $session->warehouse->code }}
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($session->isOpen())
                <a href="{{ route('distribution.sessions.counter', $session) }}" class="btn btn-rg btn-sm">Open counter</a>
            @endif
            @can('operate', $session)
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#exceptionModal">Record exception</button>
            @endcan
            @can('close', $session)
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#closeModal">Close session</button>
            @endcan
            <a href="{{ route('distribution.sessions.index') }}" class="btn btn-outline-secondary btn-sm">All sessions</a>
        </div>
    </x-slot>

    @php($coverage = $summary['eligible'] > 0 ? round(100 * $summary['served_in_cycle'] / $summary['eligible']) : 0)
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3">
            <div class="stat-label">Households served</div><div class="stat-value">{{ $summary['served'] }}</div><div class="small text-muted">in this session</div>
        </div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3">
            <div class="stat-label">Cycle coverage</div><div class="stat-value">{{ $coverage }}%</div>
            <div class="small text-muted">{{ $summary['served_in_cycle'] }} of {{ $summary['eligible'] }} entitled households</div>
            <div class="progress mt-1" style="height: 6px"><div class="progress-bar bg-success" style="width: {{ $coverage }}%"></div></div>
        </div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3">
            <div class="stat-label">Handovers</div><div class="stat-value">{{ $summary['handovers'] }}</div><div class="small text-muted">{{ $summary['offline_handovers'] }} recorded offline and synced</div>
        </div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3">
            <div class="stat-label">Exceptions</div><div class="stat-value">{{ $summary['exceptions']->sum() }}</div><div class="small text-muted">see the list below</div>
        </div></div></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Items handed over</div>
                <ul class="list-group list-group-flush small">
                    @forelse($summary['items'] as $row)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ $row['item']->name }}</span><span class="fw-semibold">{{ rtrim(rtrim(number_format($row['total'], 2), '0'), '.') }} {{ $row['item']->unit }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">Nothing issued yet.</li>
                    @endforelse
                </ul>
            </div>

            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Exceptions by type</div>
                <ul class="list-group list-group-flush small">
                    @forelse($summary['exceptions'] as $type => $n)
                        @php($t = \App\Enums\DistributionExceptionType::from($type))
                        <li class="list-group-item d-flex justify-content-between"><span class="badge {{ $t->badgeClass() }}">{{ $t->label() }}</span><span>{{ $n }}</span></li>
                    @empty
                        <li class="list-group-item text-muted">No exceptions.</li>
                    @endforelse
                </ul>
            </div>

            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Session</div>
                <div class="card-body small">
                    <dl class="row mb-0">
                        <dt class="col-5">Opened</dt><dd class="col-7">{{ $session->opened_at->format('d M Y H:i') }} by {{ $session->openedBy?->name }}</dd>
                        <dt class="col-5">Closed</dt><dd class="col-7">{{ $session->closed_at ? $session->closed_at->format('d M Y H:i').' by '.$session->closedBy?->name : '—' }}</dd>
                        @if($session->closing_notes)
                            <dt class="col-5">Closing notes</dt><dd class="col-7">{{ $session->closing_notes }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Handovers</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Time</th><th>Household</th><th>Items</th><th>By</th><th></th></tr></thead>
                        <tbody>
                        @forelse($issuances as $i)
                            <tr>
                                <td class="text-nowrap small">{{ $i->issued_at->format('d M H:i') }}</td>
                                <td>
                                    @if(Route::has('households.show'))<a href="{{ route('households.show', $i->household) }}">{{ $i->household->code }}</a>@else{{ $i->household->code }}@endif
                                    @if($i->proxy_name)<div class="small text-muted">collected by {{ $i->proxy_name }}</div>@endif
                                </td>
                                <td class="small">
                                    @foreach($i->lines->groupBy('item_id') as $rows)
                                        {{ $rows->first()->item->name }} {{ rtrim(rtrim(number_format($rows->sum('quantity'), 2), '0'), '.') }} {{ $rows->first()->item->unit }}@if(! $loop->last), @endif
                                    @endforeach
                                </td>
                                <td class="small">{{ $i->issuedBy?->name }}</td>
                                <td>@if($i->offline)<span class="badge bg-info text-dark" title="Synced {{ $i->synced_at?->format('d M H:i') }}">offline</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">No handovers yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Exceptions</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Time</th><th>Type</th><th>Household / card</th><th>Details</th><th>By</th></tr></thead>
                        <tbody>
                        @forelse($exceptions as $e)
                            <tr>
                                <td class="text-nowrap small">{{ $e->occurred_at->format('d M H:i') }}</td>
                                <td><span class="badge {{ $e->type->badgeClass() }}">{{ $e->type->label() }}</span>@if($e->offline) <span class="badge bg-info text-dark">offline</span>@endif</td>
                                <td class="small">{{ $e->household?->code ?? '—' }}@if($e->token_uid)<div class="text-muted">card …{{ substr($e->token_uid, -6) }}</div>@endif</td>
                                <td class="small">{{ $e->details }}</td>
                                <td class="small">{{ $e->recordedBy?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">No exceptions.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('operate', $session)
        <x-modal-form id="exceptionModal" title="Record exception" :action="route('distribution.sessions.exceptions', $session)" submit="Record">
            <div class="mb-3">
                <label for="type" class="form-label required">Type</label>
                <select id="type" name="type" class="form-select" required>
                    @foreach($manualTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="mb-3">
                <label for="token_uid" class="form-label">Card / token UID (if any)</label>
                <input id="token_uid" name="token_uid" class="form-control" maxlength="60">
            </div>
            <label for="details" class="form-label required">What happened</label>
            <textarea id="details" name="details" rows="3" class="form-control" required minlength="5" maxlength="1000"></textarea>
        </x-modal-form>
    @endcan

    @can('close', $session)
        <x-modal-form id="closeModal" title="Close session" :action="route('distribution.sessions.close', $session)" submit="Close session" submit-class="btn-danger">
            <p class="small text-muted">After closing, no new handovers can be recorded. Writes made offline <em>before</em> the session was closed can still be synced.</p>
            <label for="closing_notes" class="form-label">Closing notes</label>
            <textarea id="closing_notes" name="closing_notes" rows="3" class="form-control" maxlength="2000" placeholder="Stock returned, problems, households not reached…"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
