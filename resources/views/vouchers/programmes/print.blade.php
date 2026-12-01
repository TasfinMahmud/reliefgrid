<x-app-layout :title="'Vouchers '.$programme->code">
    <x-slot name="header">
        <h1 class="no-print">Voucher cards · {{ $programme->code }}</h1>
        <div class="d-flex gap-2 no-print">
            <button type="button" class="btn btn-rg btn-sm" onclick="window.print()">Print</button>
            <a href="{{ route('cash.programmes.show', $programme) }}" class="btn btn-outline-secondary btn-sm">Back</a>
        </div>
    </x-slot>

    @if($vouchers->isEmpty())
        <div class="alert alert-info">No active vouchers to print.</div>
    @endif
    <div class="row g-3">
        @foreach($vouchers as $v)
            <div class="col-md-6 col-xl-4">
                <div class="token-card p-3 h-100">
                    <div class="d-flex justify-content-between">
                        <div>
                            <div class="small text-uppercase text-muted">ReliefGrid voucher</div>
                            <div class="fw-semibold">{{ $programme->name }}</div>
                            <div class="fs-4 fw-bold">{{ $programme->money($v->value) }}</div>
                            <div class="small">Household {{ $v->household->code }} · block {{ $v->household->block->code }}</div>
                            <div class="small text-muted">Valid {{ $programme->valid_from->format('d M') }} – {{ $programme->valid_until->format('d M Y') }}</div>
                            <div class="small text-muted">Only at registered vendors · card …{{ substr($v->code, -6) }}</div>
                        </div>
                        <canvas data-qr="{{ $v->code }}" data-qr-size="120"></canvas>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</x-app-layout>
