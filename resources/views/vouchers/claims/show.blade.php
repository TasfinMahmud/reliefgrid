<x-app-layout :title="$claim->code">
    <x-slot name="header">
        <div>
            <h1>{{ $claim->code }} · {{ $claim->vendor->name }} <x-badge :status="$claim->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">Redemptions {{ $claim->period_from?->format('d M Y') ?? 'up to' }}{{ $claim->period_from ? ' – ' : ' ' }}{{ $claim->period_to->format('d M Y') }} · submitted {{ $claim->submitted_at->format('d M Y H:i') }} by {{ $claim->submittedBy?->name }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('settle', $claim)
                <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#settleModal">Settle (pay)</button>
            @endcan
            @can('review', $claim)
                @if($claim->status === \App\Enums\ClaimStatus::Discrepancy)
                    <button type="button" class="btn btn-rg btn-sm" data-bs-toggle="modal" data-bs-target="#approveModal">Approve verified amount</button>
                @endif
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal">Reject</button>
            @endcan
            <a href="{{ route('cash.claims.index') }}" class="btn btn-outline-secondary btn-sm">All claims</a>
        </div>
    </x-slot>

    @php($diff = (float) $claim->difference)
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Invoice (claimed)</div><div class="stat-value fs-4">BDT {{ number_format((float) $claim->claimed_amount, 2) }}</div><div class="small text-muted">{{ $claim->invoice_reference ?? 'no reference' }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Verified redemptions</div><div class="stat-value fs-4">BDT {{ number_format((float) $claim->verified_amount, 2) }}</div><div class="small text-muted">{{ $claim->redemption_count }} redemptions</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100" style="border-left-color: {{ abs($diff) >= 0.01 ? '#dc3545' : '#198754' }}"><div class="card-body py-3"><div class="stat-label">Difference</div><div class="stat-value fs-4 {{ abs($diff) >= 0.01 ? 'text-danger' : 'text-success' }}">{{ $diff > 0 ? '+' : '' }}{{ number_format($diff, 2) }}</div><div class="small text-muted">{{ abs($diff) >= 0.01 ? ($diff > 0 ? 'vendor claims more than recorded' : 'vendor claims less than recorded') : 'matches exactly' }}</div></div></div></div>
        <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Paid</div><div class="stat-value fs-4">{{ $claim->settled_amount !== null ? 'BDT '.number_format((float) $claim->settled_amount, 2) : '—' }}</div><div class="small text-muted">{{ $claim->settled_at ? $claim->settled_at->format('d M Y').' · ref '.$claim->payment_reference : 'not yet settled' }}</div></div></div></div>
    </div>

    @if($claim->review_note)
        <div class="alert alert-secondary"><strong>Review ({{ $claim->reviewedBy?->name }}, {{ $claim->reviewed_at?->format('d M Y') }}):</strong> {{ $claim->review_note }}</div>
    @endif

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">Redemptions in this claim</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>When</th><th>Voucher</th><th>Household</th><th class="text-end">Amount</th><th>Card checked</th><th>Recorded by</th></tr></thead>
                <tbody>
                @forelse($claim->redemptions as $r)
                    <tr>
                        <td class="small text-nowrap">{{ $r->redeemed_at->format('d M Y H:i') }}</td>
                        <td><a href="{{ route('cash.vouchers.show', $r->voucher) }}" class="font-monospace">…{{ substr($r->voucher->code, -6) }}</a></td>
                        <td>{{ $r->voucher->household->code }}</td>
                        <td class="text-end">BDT {{ number_format((float) $r->amount, 2) }}</td>
                        <td>@if($r->token_checked)<span class="badge bg-success">yes</span>@else<span class="small text-muted">no</span>@endif</td>
                        <td class="small">{{ $r->recordedBy?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-muted">{{ $claim->status === \App\Enums\ClaimStatus::Rejected ? 'Rejected – the redemptions were released for a corrected claim.' : 'No redemptions.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('review', $claim)
        @if($claim->status === \App\Enums\ClaimStatus::Discrepancy)
            <x-modal-form id="approveModal" title="Approve the verified amount" :action="route('cash.claims.approve', $claim)" submit="Approve">
                <p class="small">The vendor will be paid <strong>BDT {{ number_format((float) $claim->verified_amount, 2) }}</strong> (the recorded redemptions), not the invoice amount.</p>
                <label for="approve_note" class="form-label required">Review note</label>
                <textarea id="approve_note" name="review_note" rows="3" class="form-control" required minlength="10" maxlength="1000" placeholder="What was checked and why the difference is accepted"></textarea>
            </x-modal-form>
        @endif
        <x-modal-form id="rejectModal" title="Reject claim" :action="route('cash.claims.reject', $claim)" submit="Reject" submit-class="btn-danger">
            <p class="small text-muted">The redemptions are released and can be included in a corrected claim.</p>
            <label for="reject_note" class="form-label required">Reason</label>
            <textarea id="reject_note" name="review_note" rows="3" class="form-control" required minlength="10" maxlength="1000"></textarea>
        </x-modal-form>
    @endcan
    @can('settle', $claim)
        <x-modal-form id="settleModal" title="Settle claim" :action="route('cash.claims.settle', $claim)" submit="Record payment" submit-class="btn-success">
            <p class="small">Amount to pay: <strong>BDT {{ number_format((float) $claim->verified_amount, 2) }}</strong></p>
            <label for="payment_reference" class="form-label required">Payment reference</label>
            <input id="payment_reference" name="payment_reference" class="form-control" required maxlength="60" placeholder="e.g. bKash TXN 8F3K2L or bank transfer no.">
        </x-modal-form>
    @endcan
</x-app-layout>
