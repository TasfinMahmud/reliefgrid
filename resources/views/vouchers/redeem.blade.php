<x-app-layout title="Redeem voucher">
    <x-slot name="header">
        <div>
            <h1>Redeem a voucher</h1>
            <div class="text-muted small">Scan the voucher at the vendor's shop. Part of the value can be spent now and the rest later.</div>
        </div>
        <a href="{{ route('cash.programmes.index') }}" class="btn btn-outline-secondary btn-sm">Programmes</a>
    </x-slot>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">1 · Vendor and voucher</div>
                <form method="GET" action="{{ route('cash.redeem') }}" class="card-body">
                    <div class="mb-3">
                        <label for="vendor_id" class="form-label required">Vendor</label>
                        <select id="vendor_id" name="vendor_id" class="form-select" required>
                            <option value="">Choose the shop…</option>
                            @foreach($vendors as $v)
                                <option value="{{ $v->id }}" @selected($vendorId === $v->id)>{{ $v->display_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <label for="code" class="form-label required">Voucher code</label>
                    <div class="input-group">
                        <input id="code" name="code" class="form-control font-monospace" value="{{ $code }}" required maxlength="40" placeholder="Scan the QR on the voucher" autofocus>
                        <button class="btn btn-rg">Check</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">2 · Verify and redeem</div>
                <div class="card-body">
                    @if(! $check)
                        <p class="text-muted mb-0">Scan a voucher to check it.</p>
                    @elseif(! $check['ok'])
                        <div class="alert alert-danger mb-0"><strong>Not accepted.</strong> {{ $check['message'] }}</div>
                    @else
                        @php($voucher = $check['voucher'])
                        <div class="mb-3">
                            <div class="fs-5 fw-semibold">{{ $voucher->household->code }} · {{ $voucher->household->head_name }}</div>
                            <div class="small text-muted">{{ $voucher->programme->name }} · block {{ $voucher->household->block->code }} · valid until {{ $voucher->programme->valid_until->format('d M Y') }}</div>
                        </div>
                        <div class="d-flex gap-4 mb-3">
                            <div><div class="small text-muted">Voucher value</div><div class="fw-semibold">{{ $voucher->programme->money($voucher->value) }}</div></div>
                            <div><div class="small text-muted">Available now</div><div class="fw-bold fs-4 text-success">{{ $voucher->programme->money($check['balance']) }}</div></div>
                        </div>
                        <form method="POST" action="{{ route('cash.redeem.store') }}" class="row g-2 align-items-end">
                            @csrf
                            <input type="hidden" name="code" value="{{ $voucher->code }}">
                            <input type="hidden" name="vendor_id" value="{{ $vendorId }}">
                            <div class="col-md-4">
                                <label for="amount" class="form-label required">Amount spent (BDT)</label>
                                <input id="amount" type="number" step="0.01" min="0.01" max="{{ $check['balance'] }}" name="amount" class="form-control" value="{{ old('amount', $check['balance']) }}" required>
                            </div>
                            <div class="col-md-5">
                                <label for="token_uid" class="form-label">Household card (optional check)</label>
                                <input id="token_uid" name="token_uid" class="form-control font-monospace" maxlength="60" placeholder="Scan the household token">
                            </div>
                            <div class="col-md-3"><button class="btn btn-success w-100" @disabled(! $vendorId)>Redeem</button></div>
                            @unless($vendorId)<div class="col-12 small text-danger">Choose the vendor first.</div>@endunless
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
