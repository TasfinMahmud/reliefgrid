@php($fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<x-app-layout :title="'Manifest '.$dispatch->code">
    <x-slot name="header">
        <h1 class="no-print">Manifest {{ $dispatch->code }}</h1>
        <div class="d-flex gap-2 no-print">
            <button type="button" class="btn btn-rg btn-sm" onclick="window.print()">Print</button>
            <a href="{{ route('dispatches.show', $dispatch) }}" class="btn btn-outline-secondary btn-sm">Back</a>
        </div>
    </x-slot>

    <div class="card shadow-sm mx-auto" style="max-width: 900px">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-start mb-4">
                <div>
                    <div class="text-uppercase small text-muted">ReliefGrid · Delivery manifest</div>
                    <h2 class="h3 mb-0">{{ $dispatch->code }}</h2>
                    <div class="small">Status: {{ $dispatch->status->label() }} · printed {{ now()->format('d M Y H:i') }}</div>
                </div>
                <canvas data-qr="{{ $dispatch->code }}" data-qr-size="110"></canvas>
            </div>

            <div class="row mb-4 small">
                <div class="col-6">
                    <div class="fw-semibold text-uppercase text-muted">From</div>
                    {{ $dispatch->warehouse->code }} · {{ $dispatch->warehouse->name }}<br>{{ $dispatch->warehouse->address }}
                </div>
                <div class="col-6">
                    <div class="fw-semibold text-uppercase text-muted">To</div>
                    {{ $dispatch->destination_point }}<br>Block {{ $dispatch->destinationBlock->display_name }}
                </div>
                <div class="col-6 mt-3">
                    <div class="fw-semibold text-uppercase text-muted">Vehicle</div>
                    {{ $dispatch->vehicle?->display_name ?? 'Not assigned' }}
                </div>
                <div class="col-6 mt-3">
                    <div class="fw-semibold text-uppercase text-muted">Driver</div>
                    {{ $dispatch->vehicle?->driver_name ?? '—' }} {{ $dispatch->vehicle?->driver_phone }}
                </div>
                <div class="col-6 mt-3">
                    <div class="fw-semibold text-uppercase text-muted">Planned for</div>
                    {{ $dispatch->planned_for->format('d M Y') }}
                </div>
                <div class="col-6 mt-3">
                    <div class="fw-semibold text-uppercase text-muted">Departed</div>
                    {{ $dispatch->dispatched_at?->format('d M Y H:i') ?? '—' }} {{ $dispatch->dispatchedBy?->name }}
                </div>
            </div>

            <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-light"><tr><th>#</th><th>Item</th><th>Batch</th><th>Expiry</th><th class="text-end">Quantity</th><th style="width: 18%">Received (count)</th></tr></thead>
                <tbody>
                @foreach($dispatch->lines as $i => $line)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $line->item->name }}</td>
                        <td>{{ $line->batch->batch_number }}</td>
                        <td>{{ $line->batch->expiry_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-end">{{ $fmt($line->quantity) }} {{ $line->item->unit }}</td>
                        <td></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            <div class="small text-muted mb-5">Estimated load ≈ {{ $fmt($dispatch->estimatedLoadKg()) }} kg @if($dispatch->pieceCount()) + {{ $fmt($dispatch->pieceCount()) }} pieces @endif</div>

            <div class="row text-center small mt-5">
                <div class="col-4"><div class="border-top pt-2">Dispatched by (warehouse)</div></div>
                <div class="col-4"><div class="border-top pt-2">Driver</div></div>
                <div class="col-4"><div class="border-top pt-2">Received by (distribution point)</div></div>
            </div>
        </div>
    </div>
</x-app-layout>
