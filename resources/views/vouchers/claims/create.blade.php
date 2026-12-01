<x-app-layout title="Submit vendor claim">
    <x-slot name="header">
        <h1>Submit a vendor claim</h1>
        <a href="{{ route('cash.claims.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <form method="POST" action="{{ route('cash.claims.store') }}" class="card-body">
                    @csrf
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="vendor_id" class="form-label required">Vendor</label>
                            <select id="vendor_id" name="vendor_id" class="form-select" required>
                                <option value="">Choose…</option>
                                @foreach($vendors as $v)
                                    <option value="{{ $v->id }}" @selected(old('vendor_id', $vendorId) == $v->id)>{{ $v->display_name }} – {{ $v->unclaimed['count'] }} unclaimed (BDT {{ number_format($v->unclaimed['total'], 2) }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="period_from" class="form-label">Redemptions from</label>
                            <input id="period_from" type="date" name="period_from" class="form-control" value="{{ old('period_from') }}">
                            <div class="form-text">Leave empty to include everything not yet claimed.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="period_to" class="form-label required">Up to and including</label>
                            <input id="period_to" type="date" name="period_to" class="form-control" value="{{ old('period_to', now()->toDateString()) }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="claimed_amount" class="form-label required">Amount on the vendor's invoice (BDT)</label>
                            <input id="claimed_amount" type="number" step="0.01" min="0.01" name="claimed_amount" class="form-control" value="{{ old('claimed_amount') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="invoice_reference" class="form-label">Invoice reference</label>
                            <input id="invoice_reference" name="invoice_reference" class="form-control" value="{{ old('invoice_reference') }}" maxlength="60">
                        </div>
                    </div>
                    <div class="mt-4"><button class="btn btn-rg">Submit and reconcile</button></div>
                </form>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card shadow-sm"><div class="card-body small text-muted">
                <p class="fw-semibold text-dark mb-2">How reconciliation works</p>
                <p>The claim takes every redemption recorded at this vendor in the period that is not already in another claim, and adds them up (the <em>verified amount</em>).</p>
                <p>If the invoice equals the verified amount, the claim is <strong>reconciled</strong> and can be paid. If not, it is raised as a <strong>discrepancy</strong>: a coordinator reviews it and either approves payment of the verified amount or rejects it.</p>
                <p class="mb-0">Only the verified amount is ever paid, and the person who submits a claim cannot approve or pay it.</p>
            </div></div>
        </div>
    </div>
</x-app-layout>
