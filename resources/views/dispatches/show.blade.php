@php($fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<x-app-layout :title="$dispatch->code">
    <x-slot name="header">
        <div>
            <h1>{{ $dispatch->code }} <x-badge :status="$dispatch->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">{{ $dispatch->warehouse->code }} → {{ $dispatch->destinationBlock->display_name }} · {{ $dispatch->destination_point }} · planned for {{ $dispatch->planned_for->format('d M Y') }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('depart', $dispatch)
                <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#departModal" @disabled($dispatch->lines->isEmpty() || ! $dispatch->vehicle)>Dispatch now</button>
            @endcan
            @can('track', $dispatch)
                <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#trackModal">Update tracking</button>
            @endcan
            @can('receive', $dispatch)
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#receiveModal">Confirm receipt</button>
            @endcan
            @if($dispatch->lines->isNotEmpty())
                <a href="{{ route('dispatches.manifest', $dispatch) }}" class="btn btn-outline-secondary btn-sm" target="_blank">Manifest</a>
            @endif
            @can('update', $dispatch)
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#cancelModal">Cancel</button>
            @endcan
            <a href="{{ route('dispatches.index') }}" class="btn btn-outline-secondary btn-sm">All dispatches</a>
        </div>
    </x-slot>

    @if($dispatch->status !== \App\Enums\DispatchStatus::Cancelled)
        @php($steps = [\App\Enums\DispatchStatus::Planned, \App\Enums\DispatchStatus::Dispatched, \App\Enums\DispatchStatus::InTransit, \App\Enums\DispatchStatus::Arrived, \App\Enums\DispatchStatus::Delivered])
        @php($currentIdx = array_search($dispatch->status, $steps, true))
        <div class="card shadow-sm mb-4"><div class="card-body py-2">
            <div class="d-flex flex-wrap align-items-center gap-2 small">
                @foreach($steps as $i => $step)
                    <span class="badge rounded-pill {{ $i <= $currentIdx ? 'bg-success' : 'bg-light text-muted border' }}">{{ $i + 1 }}. {{ $step->label() }}</span>
                    @if(! $loop->last)<span class="text-muted">→</span>@endif
                @endforeach
            </div>
        </div></div>
    @endif

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Details</div>
                <div class="card-body small">
                    <dl class="row mb-0">
                        <dt class="col-5">From</dt><dd class="col-7">{{ $dispatch->warehouse->code }} · {{ $dispatch->warehouse->name }}</dd>
                        <dt class="col-5">To</dt><dd class="col-7">{{ $dispatch->destinationBlock->display_name }}<br>{{ $dispatch->destination_point }}</dd>
                        <dt class="col-5">Vehicle</dt><dd class="col-7">{{ $dispatch->vehicle?->display_name ?? '—' }}@if($dispatch->vehicle?->driver_name)<br>Driver {{ $dispatch->vehicle->driver_name }} {{ $dispatch->vehicle->driver_phone }}@endif</dd>
                        <dt class="col-5">Planned by</dt><dd class="col-7">{{ $dispatch->createdBy?->name }}</dd>
                        <dt class="col-5">Departed</dt><dd class="col-7">{{ $dispatch->dispatched_at ? $dispatch->dispatched_at->format('d M Y H:i').' · '.$dispatch->dispatchedBy?->name : '—' }}</dd>
                        <dt class="col-5">Arrived</dt><dd class="col-7">{{ $dispatch->arrived_at?->format('d M Y H:i') ?? '—' }}</dd>
                        <dt class="col-5">Received</dt><dd class="col-7">{{ $dispatch->delivered_at ? $dispatch->delivered_at->format('d M Y H:i').' · signed by '.$dispatch->received_by_name.' (recorded by '.$dispatch->receivedBy?->name.')' : '—' }}</dd>
                        @if($dispatch->notes)<dt class="col-5">Notes</dt><dd class="col-7">{{ $dispatch->notes }}</dd>@endif
                        @if($dispatch->receipt_notes)<dt class="col-5">Receipt notes</dt><dd class="col-7">{{ $dispatch->receipt_notes }}</dd>@endif
                        @if($dispatch->cancel_reason)<dt class="col-5">Cancelled</dt><dd class="col-7">{{ $dispatch->cancelled_at?->format('d M Y H:i') }} – {{ $dispatch->cancel_reason }}</dd>@endif
                    </dl>
                </div>
            </div>

            @can('update', $dispatch)
                <div class="card shadow-sm mb-4">
                    <div class="card-header fw-semibold">Assign vehicle</div>
                    <form method="POST" action="{{ route('dispatches.vehicle', $dispatch) }}" class="card-body">
                        @csrf
                        <select aria-label="Vehicle" name="vehicle_id" class="form-select form-select-sm mb-2" required>
                            <option value="">Choose…</option>
                            @foreach($vehicles as $v)
                                @php($busy = $v->currentDispatch())
                                <option value="{{ $v->id }}" @selected($dispatch->vehicle_id === $v->id)>{{ $v->display_name }}{{ $busy ? ' – on the road ('.$busy->code.')' : '' }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-outline-secondary btn-sm">Assign</button>
                    </form>
                </div>
            @endcan

            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Tracking</div>
                <div class="card-body">
                    <ul class="timeline mb-0">
                        @foreach($dispatch->events as $e)
                            <li>
                                <div class="d-flex justify-content-between">
                                    <span><x-badge :status="$e->status" class="me-1" />@if($e->location)<span class="fw-semibold">{{ $e->location }}</span> · @endif{{ $e->note }}</span>
                                </div>
                                <div class="small text-muted">{{ $e->created_at->format('d M Y H:i') }} · {{ $e->user?->name ?? 'system' }}</div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Load</span>
                    @if($dispatch->lines->isNotEmpty())
                        @php($load = $dispatch->estimatedLoadKg())
                        <span class="small {{ $dispatch->vehicle?->capacity_kg && $load > (float) $dispatch->vehicle->capacity_kg ? 'text-danger fw-semibold' : 'text-muted' }}">
                            ≈ {{ $fmt($load) }} kg @if($dispatch->pieceCount()) + {{ $fmt($dispatch->pieceCount()) }} pieces @endif
                            @if($dispatch->vehicle?->capacity_kg) · capacity {{ $fmt($dispatch->vehicle->capacity_kg) }} kg @endif
                        </span>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>Item</th><th>Batch</th><th class="text-end">Dispatched</th><th class="text-end">Received</th><th class="text-end">Difference</th><th></th></tr></thead>
                        <tbody>
                        @forelse($dispatch->lines as $line)
                            @php($diff = $line->received_quantity !== null ? (float) $line->received_quantity - (float) $line->quantity : null)
                            <tr>
                                <td>{{ $line->item->name }}</td>
                                <td class="small"><a href="{{ route('stock.batch', $line->batch) }}">{{ $line->batch->batch_number }}</a>@if($line->batch->expiry_date)<div class="text-muted">exp. {{ $line->batch->expiry_date->format('d M Y') }}</div>@endif</td>
                                <td class="text-end">{{ $fmt($line->quantity) }} {{ $line->item->unit }}</td>
                                <td class="text-end">{{ $line->received_quantity !== null ? $fmt($line->received_quantity).' '.$line->item->unit : '—' }}@if($line->condition_note)<div class="small text-muted">{{ $line->condition_note }}</div>@endif</td>
                                <td class="text-end">@if($diff !== null)<span class="{{ abs($diff) >= 0.01 ? 'text-danger fw-semibold' : 'text-success' }}">{{ $diff > 0 ? '+' : '' }}{{ $fmt($diff) }}</span>@endif</td>
                                <td class="text-end">
                                    @can('update', $dispatch)
                                        <form method="POST" action="{{ route('dispatches.lines.destroy', [$dispatch, $line]) }}">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0">remove</button></form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">No items on this dispatch yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @can('update', $dispatch)
                    <form method="POST" action="{{ route('dispatches.lines.store', $dispatch) }}" class="card-footer bg-white row g-2 align-items-end mx-0">
                        @csrf
                        <div class="col-md-7">
                            <label for="stock_batch_id" class="form-label small mb-1">Add from batch (first-expiry first)</label>
                            <select id="stock_batch_id" name="stock_batch_id" class="form-select form-select-sm" required>
                                <option value="">Choose…</option>
                                @foreach($batches as $row)
                                    <option value="{{ $row['batch']->id }}">{{ $row['batch']->item->name }} · {{ $row['batch']->batch_number }}{{ $row['batch']->expiry_date ? ' · exp. '.$row['batch']->expiry_date->format('d M Y') : '' }} · {{ $fmt($row['free']) }} {{ $row['batch']->item->unit }} free</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="quantity" class="form-label small mb-1">Quantity</label>
                            <input id="quantity" type="number" name="quantity" step="0.01" min="0.01" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Add</button></div>
                    </form>
                @endcan
            </div>

            @if($dispatch->discrepancies->isNotEmpty())
                <div class="card shadow-sm border-danger">
                    <div class="card-header fw-semibold text-danger">Delivery discrepancies</div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light"><tr><th>Item</th><th class="text-end">Dispatched</th><th class="text-end">Received</th><th class="text-end">Difference</th><th>Status</th><th>Resolution</th></tr></thead>
                            <tbody>
                            @foreach($dispatch->discrepancies as $d)
                                <tr>
                                    <td>{{ $d->item->name }} <span class="badge {{ $d->type === 'shortage' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $d->type }}</span></td>
                                    <td class="text-end">{{ $fmt($d->dispatched_quantity) }}</td>
                                    <td class="text-end">{{ $fmt($d->received_quantity) }}</td>
                                    <td class="text-end fw-semibold">{{ (float) $d->difference > 0 ? '+' : '' }}{{ $fmt($d->difference) }} {{ $d->item->unit }}</td>
                                    <td><x-badge :status="$d->status" /></td>
                                    <td class="small">
                                        @if($d->resolution_note){{ $d->resolution_note }}<div class="text-muted">{{ $d->resolvedBy?->name }} · {{ $d->resolved_at?->format('d M Y') }}</div>@endif
                                        @can('resolve', $d)
                                            <form method="POST" action="{{ route('dispatches.discrepancies.resolve', $d) }}" class="d-flex gap-1">
                                                @csrf
                                                <input name="resolution_note" class="form-control form-control-sm" placeholder="How was it resolved?" required minlength="10">
                                                <button class="btn btn-outline-success btn-sm">Resolve</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @can('depart', $dispatch)
        <x-modal-form id="departModal" title="Dispatch now" :action="route('dispatches.depart', $dispatch)" submit="Confirm departure">
            <p class="small">Departure issues every line from the <strong>{{ $dispatch->warehouse->code }}</strong> stock ledger and locks the manifest. The vehicle must be free and not overloaded.</p>
            <label for="note" class="form-label">Departure note</label>
            <input id="note" name="note" class="form-control" maxlength="500" placeholder="e.g. Loaded 08:10, seal no. 4471">
        </x-modal-form>
    @endcan

    @can('track', $dispatch)
        <x-modal-form id="trackModal" title="Update tracking" :action="route('dispatches.track', $dispatch)" submit="Save update">
            <div class="mb-3">
                <label for="track_status" class="form-label required">Status</label>
                <select id="track_status" name="status" class="form-select" required>
                    <option value="in_transit">In transit (checkpoint / delay)</option>
                    <option value="arrived">Arrived at destination</option>
                </select>
            </div>
            <div class="mb-3">
                <label for="location" class="form-label">Location</label>
                <input id="location" name="location" class="form-control" maxlength="120" placeholder="e.g. Kutupalong checkpoint">
            </div>
            <label for="track_note" class="form-label">Note</label>
            <input id="track_note" name="note" class="form-control" maxlength="500" placeholder="e.g. Road flooded, 30 min delay">
        </x-modal-form>
    @endcan

    @can('receive', $dispatch)
        <x-modal-form id="receiveModal" title="Confirm receipt" :action="route('dispatches.receive', $dispatch)" submit="Confirm receipt" submit-class="btn-success">
            <p class="small text-muted">Count what arrived in good condition. Any difference creates a discrepancy record automatically.</p>
            <div class="mb-3">
                <label for="received_by_name" class="form-label required">Received / signed by</label>
                <input id="received_by_name" name="received_by_name" class="form-control" required maxlength="120" placeholder="Name of the person at the distribution point">
            </div>
            <table class="table table-sm align-middle">
                <thead><tr><th>Item</th><th class="text-end">Sent</th><th style="width: 7rem">Received</th><th>Condition</th></tr></thead>
                <tbody>
                @foreach($dispatch->lines as $line)
                    <tr>
                        <td class="small">{{ $line->item->name }}<div class="text-muted">{{ $line->batch->batch_number }}</div></td>
                        <td class="text-end small">{{ $fmt($line->quantity) }}</td>
                        <td><input type="number" name="received[{{ $line->id }}]" step="0.01" min="0" class="form-control form-control-sm" value="{{ $fmt($line->quantity) }}" required></td>
                        <td><input name="condition[{{ $line->id }}]" class="form-control form-control-sm" maxlength="255" placeholder="e.g. 2 bags torn"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <label for="receipt_notes" class="form-label">Notes</label>
            <textarea id="receipt_notes" name="receipt_notes" rows="2" class="form-control" maxlength="1000"></textarea>
        </x-modal-form>
    @endcan

    @can('update', $dispatch)
        <x-modal-form id="cancelModal" title="Cancel dispatch" :action="route('dispatches.cancel', $dispatch)" submit="Cancel dispatch" submit-class="btn-danger">
            <label for="cancel_reason" class="form-label required">Reason</label>
            <textarea id="cancel_reason" name="cancel_reason" rows="3" class="form-control" required minlength="5" maxlength="500"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
