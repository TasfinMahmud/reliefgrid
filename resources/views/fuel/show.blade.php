<x-app-layout :title="$enrolment->code">
    <x-slot name="header">
        <div>
            <h1>{{ $enrolment->code }} · {{ $enrolment->household->code }} <x-badge :status="$enrolment->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small"><a href="{{ route('households.show', $enrolment->household) }}">{{ $enrolment->household->head_name }}</a> · {{ $enrolment->household->household_size }} members · {{ $enrolment->block->display_name }} · enrolled {{ $enrolment->enrolled_at->format('d M Y') }} by {{ $enrolment->enrolledBy->name }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('handover', $enrolment)
                <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#refillModal">Refill</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#exchangeModal">Return / exchange cylinder</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#safetyModal">Safety check</button>
            @endcan
            @can('manage', $enrolment)
                @if($enrolment->status === \App\Enums\FuelEnrolmentStatus::Suspended)
                    <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#reactivateModal">Reactivate</button>
                @endif
                @if($enrolment->status === \App\Enums\FuelEnrolmentStatus::Exited)
                    @can('create', \App\Models\FuelEnrolment::class)
                        <a href="{{ route('fuel.create', ['household_id' => $enrolment->household_id]) }}" class="btn btn-rg btn-sm">Enrol again</a>
                    @endcan
                @endif
                @if($enrolment->status !== \App\Enums\FuelEnrolmentStatus::Exited)
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#exitModal">Exit programme</button>
                @endif
            @endcan
            <a href="{{ route('fuel.index') }}" class="btn btn-outline-secondary btn-sm">All enrolments</a>
        </div>
    </x-slot>

    @if($enrolment->isOverdue())
        <div class="alert alert-danger">Overdue: {{ $enrolment->daysSinceLastFill() }} days since the last full cylinder, interval {{ $enrolment->refill_interval_days }} days. Visit the household – it may have gone back to firewood.</div>
    @elseif($enrolment->isActive() && $early)
        <div class="alert alert-warning">A refill today would be early ({{ $enrolment->daysSinceLastFill() }} of {{ $enrolment->refill_interval_days }} days). A reason is required.</div>
    @endif
    @if($enrolment->status === \App\Enums\FuelEnrolmentStatus::Suspended)
        <div class="alert alert-warning">Suspended after a safety check: {{ $enrolment->safety_notes }}. No refill until the stove or hose is fixed and the enrolment is reactivated.</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Refill rhythm</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-6">Interval</dt><dd class="col-6">every {{ $enrolment->refill_interval_days }} days ({{ $enrolment->cylinder_size_kg }} kg cylinder)</dd>
                        <dt class="col-6">Last full cylinder</dt><dd class="col-6">{{ $enrolment->lastFillAt()?->format('d M Y') }} ({{ $enrolment->daysSinceLastFill() }} days ago)</dd>
                        <dt class="col-6">Next refill due</dt><dd class="col-6">{{ $enrolment->nextRefillDue()?->format('d M Y') }}</dd>
                        <dt class="col-6">Refills so far</dt><dd class="col-6">{{ $enrolment->refill_count }}@if($enrolment->early_refill_count) · <span class="text-warning">{{ $enrolment->early_refill_count }} early</span>@endif</dd>
                        <dt class="col-6">Current cylinder</dt><dd class="col-6">{{ $enrolment->current_cylinder_serial ?? '—' }}</dd>
                        <dt class="col-6">Stove</dt><dd class="col-6">{{ $enrolment->stove_serial ?? '—' }}</dd>
                        <dt class="col-6">Last safety check</dt><dd class="col-6">{{ ($enrolment->last_safety_check_at ?? $enrolment->enrolled_at)->format('d M Y') }} · {{ $enrolment->safety_check_result ?? 'ok' }}@if($enrolment->safetyCheckDue()) <span class="badge bg-warning text-dark">due</span>@endif</dd>
                        @if($enrolment->exit_reason)<dt class="col-6">Left the programme</dt><dd class="col-6">{{ $enrolment->exited_at?->format('d M Y') }} – {{ $enrolment->exit_reason }}</dd>@endif
                        @if($enrolment->notes)<dt class="col-6">Notes</dt><dd class="col-6">{{ $enrolment->notes }}</dd>@endif
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Handovers</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>When</th><th>Type</th><th>Cylinder out / in</th><th>From</th><th>By</th><th>Note</th></tr></thead>
                        <tbody>
                        @foreach($enrolment->distributions as $d)
                            <tr>
                                <td class="small text-nowrap">{{ $d->distributed_at->format('d M Y') }}</td>
                                <td><span class="badge {{ $d->badgeClass() }}">{{ $d->typeLabel() }}{{ $d->early ? ' – early' : '' }}</span>@if($d->days_since_last !== null)<div class="small text-muted">after {{ $d->days_since_last }} d</div>@endif</td>
                                <td class="small">{{ $d->cylinder_serial_out ?? '—' }} / {{ $d->cylinder_serial_in ?? '—' }}</td>
                                <td class="small">{{ $d->warehouse?->code ?? '—' }}{{ $d->stock_movement_id ? ' (ledger)' : '' }}</td>
                                <td class="small">{{ $d->distributedBy->name }}</td>
                                <td class="small">{{ $d->reason ? 'Reason: '.$d->reason.' ' : '' }}{{ $d->note }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('handover', $enrolment)
        <x-modal-form id="refillModal" title="Refill – hand over a full cylinder" :action="route('fuel.refill', $enrolment)" submit="Record refill">
            <div class="row g-2">
                <div class="col-md-6"><label class="form-label">Full cylinder serial</label><input name="cylinder_serial_out" class="form-control" maxlength="40"></div>
                <div class="col-md-6"><label class="form-label">Empty cylinder taken back</label><input name="cylinder_serial_in" class="form-control" maxlength="40" value="{{ $enrolment->current_cylinder_serial }}"></div>
                <div class="col-12"><label class="form-label">Issued from</label>
                    <select aria-label="Warehouse" name="warehouse_id" class="form-select"><option value="">Not from the stock ledger</option>@foreach($stock as $row)<option value="{{ $row['warehouse']->id }}" @disabled($row['balance'] < 1)>{{ $row['warehouse']->code }} ({{ (int) $row['balance'] }} in stock)</option>@endforeach</select></div>
                @if($early)<div class="col-12"><label class="form-label required">Reason for the early refill</label><input name="reason" class="form-control" maxlength="500" required placeholder="e.g. cylinder leaked and was replaced"></div>@endif
                <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="500"></div>
            </div>
        </x-modal-form>
        <x-modal-form id="exchangeModal" title="Return or exchange a cylinder" :action="route('fuel.exchange', $enrolment)" submit="Record">
            <div class="row g-2">
                <div class="col-12">
                    <div class="form-check"><input class="form-check-input" type="radio" name="type" id="type_exchange" value="exchange" checked><label class="form-check-label" for="type_exchange">Exchange a faulty cylinder (new full cylinder given, no new interval)</label></div>
                    <div class="form-check"><input class="form-check-input" type="radio" name="type" id="type_return" value="return"><label class="form-check-label" for="type_return">Return only (household hands the cylinder back)</label></div>
                </div>
                <div class="col-md-6"><label class="form-label">Cylinder taken back</label><input name="cylinder_serial_in" class="form-control" maxlength="40" value="{{ $enrolment->current_cylinder_serial }}"></div>
                <div class="col-md-6"><label class="form-label">New cylinder serial (exchange)</label><input name="cylinder_serial_out" class="form-control" maxlength="40"></div>
                <div class="col-12"><label class="form-label">Issued from (exchange)</label>
                    <select aria-label="Warehouse" name="warehouse_id" class="form-select"><option value="">Not from the stock ledger</option>@foreach($stock as $row)<option value="{{ $row['warehouse']->id }}" @disabled($row['balance'] < 1)>{{ $row['warehouse']->code }} ({{ (int) $row['balance'] }} in stock)</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="500" placeholder="e.g. valve leaking"></div>
            </div>
        </x-modal-form>
        <x-modal-form id="safetyModal" title="Stove and hose safety check" :action="route('fuel.safety', $enrolment)" submit="Record check">
            <div class="form-check"><input class="form-check-input" type="radio" name="result" id="result_ok" value="ok" checked><label class="form-check-label" for="result_ok">OK – stove, regulator and hose in good condition</label></div>
            <div class="form-check mb-3"><input class="form-check-input" type="radio" name="result" id="result_issues" value="issues"><label class="form-check-label" for="result_issues">Issues found – suspend refills until fixed</label></div>
            <label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control" maxlength="500" placeholder="required when issues are found"></textarea>
        </x-modal-form>
    @endcan
    @can('manage', $enrolment)
        <x-modal-form id="reactivateModal" title="Reactivate the enrolment" :action="route('fuel.reactivate', $enrolment)" submit="Reactivate" submitClass="btn-success">
            <label class="form-label">What was fixed</label><input name="note" class="form-control" maxlength="500">
        </x-modal-form>
        <x-modal-form id="exitModal" title="Exit the programme" :action="route('fuel.exit', $enrolment)" submit="Exit" submitClass="btn-outline-danger">
            <label class="form-label required">Reason</label><textarea name="reason" rows="2" class="form-control" required minlength="5" maxlength="500" placeholder="e.g. household relocated to Camp 7"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
