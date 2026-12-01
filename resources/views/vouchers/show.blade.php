<x-app-layout :title="'Voucher …'.substr($voucher->code, -6)">
    <x-slot name="header">
        <div>
            <h1>Voucher …{{ substr($voucher->code, -6) }} <x-badge :status="$voucher->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small"><a href="{{ route('cash.programmes.show', $voucher->programme) }}">{{ $voucher->programme->code }} · {{ $voucher->programme->name }}</a> · household {{ $voucher->household->code }} ({{ $voucher->household->block->code }})</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('cash.vouchers.card', $voucher) }}" class="btn btn-outline-secondary btn-sm" target="_blank">Print card</a>
            @can('cancel', $voucher)
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#cancelModal">Cancel voucher</button>
            @endcan
        </div>
    </x-slot>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="small text-muted">Value</div><div class="fs-4 fw-semibold">{{ $voucher->programme->money($voucher->value) }}</div>
                    <div class="small text-muted mt-2">Redeemed</div><div>{{ $voucher->programme->money($voucher->redeemedAmount()) }}</div>
                    <div class="small text-muted mt-2">Balance</div><div class="fw-semibold text-success">{{ $voucher->programme->money($voucher->balance()) }}</div>
                    <div class="small text-muted mt-2">Issued</div><div>{{ $voucher->issued_at->format('d M Y') }}</div>
                    @if($voucher->cancelled_at)
                        <div class="small text-muted mt-2">Cancelled</div><div>{{ $voucher->cancelled_at->format('d M Y') }} – {{ $voucher->cancel_reason }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Redemptions</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light"><tr><th>When</th><th>Vendor</th><th class="text-end">Amount</th><th>Card checked</th><th>Claim</th><th>Recorded by</th></tr></thead>
                        <tbody>
                        @forelse($voucher->redemptions as $r)
                            <tr>
                                <td class="small text-nowrap">{{ $r->redeemed_at->format('d M Y H:i') }}</td>
                                <td>{{ $r->vendor->display_name }}</td>
                                <td class="text-end">{{ $voucher->programme->money($r->amount) }}</td>
                                <td>@if($r->token_checked)<span class="badge bg-success">yes</span>@else<span class="text-muted small">no</span>@endif</td>
                                <td>@if($r->claim)<a href="{{ route('cash.claims.show', $r->claim) }}">{{ $r->claim->code }}</a>@else<span class="text-muted small">not claimed</span>@endif</td>
                                <td class="small">{{ $r->recordedBy?->name }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-muted">Not used yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('cancel', $voucher)
        <x-modal-form id="cancelModal" title="Cancel voucher" :action="route('cash.vouchers.cancel', $voucher)" submit="Cancel voucher" submit-class="btn-danger">
            <p class="small text-muted">The remaining balance can no longer be spent. Redemptions already made stay valid.</p>
            <label for="cancel_reason" class="form-label required">Reason</label>
            <textarea id="cancel_reason" name="cancel_reason" rows="3" class="form-control" required minlength="5" maxlength="500" placeholder="e.g. Voucher reported stolen"></textarea>
        </x-modal-form>
    @endcan
</x-app-layout>
