<x-app-layout :title="$programme->code">
    <x-slot name="header">
        <div>
            <h1>{{ $programme->code }} · {{ $programme->name }} <x-badge :status="$programme->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">
                {{ $programme->cycle->name }} · valid {{ $programme->valid_from->format('d M Y') }} – {{ $programme->valid_until->format('d M Y') }} ·
                value {{ $programme->money($programme->base_value) }} + {{ $programme->money($programme->per_member_value) }} per member{{ $programme->max_value ? ', max '.$programme->money($programme->max_value) : '' }}
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('issue', $programme)
                <x-confirm-form :action="route('cash.programmes.issue', $programme)" :confirm="'Issue '.$preview['households'].' vouchers worth '.$programme->money($preview['total']).' in total?'">
                    <button class="btn btn-rg btn-sm">Issue vouchers</button>
                </x-confirm-form>
            @endcan
            @unless($programme->isDraft())
                <a href="{{ route('cash.programmes.print', $programme) }}" class="btn btn-outline-secondary btn-sm" target="_blank">Print voucher cards</a>
            @endunless
            @can('close', $programme)
                <x-confirm-form :action="route('cash.programmes.close', $programme)" confirm="Close this programme? Remaining balances can no longer be spent.">
                    <button class="btn btn-outline-danger btn-sm">Close programme</button>
                </x-confirm-form>
            @endcan
            <a href="{{ route('cash.programmes.index') }}" class="btn btn-outline-secondary btn-sm">All programmes</a>
        </div>
    </x-slot>

    @if($programme->isDraft())
        <div class="alert alert-info">Draft: this is a preview of the vouchers that will be issued to every active household entitled in <strong>{{ $programme->cycle->name }}</strong>.</div>
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Households</div><div class="stat-value">{{ $preview['households'] }}</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Total value</div><div class="stat-value fs-4">{{ $programme->money($preview['total']) }}</div></div></div></div>
        </div>
        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>Household</th><th>Head</th><th>Block</th><th class="text-end">Size</th><th class="text-end">Voucher value</th></tr></thead>
                    <tbody>
                    @foreach($preview['rows'] as $row)
                        <tr><td>{{ $row['household']->code }}</td><td>{{ $row['household']->head_name }}</td><td>{{ $row['household']->block->code }}</td><td class="text-end">{{ $row['size'] }}</td><td class="text-end">{{ $programme->money($row['value']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        @php($rate = $totals['value'] > 0 ? round(100 * $totals['redeemed'] / $totals['value']) : 0)
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Vouchers</div><div class="stat-value">{{ $totals['vouchers'] }}</div><div class="small text-muted">{{ $totals['fully_redeemed'] }} fully redeemed · {{ $totals['cancelled'] }} cancelled</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Value issued</div><div class="stat-value fs-4">{{ $programme->money($totals['value']) }}</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Redeemed</div><div class="stat-value fs-4">{{ $programme->money($totals['redeemed']) }}</div>
                <div class="progress mt-1" style="height: 6px"><div class="progress-bar bg-success" style="width: {{ $rate }}%"></div></div><div class="small text-muted">{{ $rate }}%</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body py-3"><div class="stat-label">Still spendable</div><div class="stat-value fs-4">{{ $programme->money($totals['outstanding']) }}</div></div></div></div>
        </div>

        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-4"><input name="q" class="form-control" value="{{ request('q') }}" placeholder="Household code or name"></div>
            <div class="col-md-3">
                <select aria-label="Status" name="status" class="form-select">
                    <option value="">Any status</option>
                    @foreach(\App\Enums\VoucherStatus::cases() as $s)
                        <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
        </form>

        <div class="card shadow-sm">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light"><tr><th>Voucher</th><th>Household</th><th>Block</th><th class="text-end">Value</th><th class="text-end">Redeemed</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($vouchers as $v)
                        <tr>
                            <td><a href="{{ route('cash.vouchers.show', $v) }}" class="font-monospace">…{{ substr($v->code, -6) }}</a></td>
                            <td>{{ $v->household->code }} · {{ $v->household->head_name }}</td>
                            <td>{{ $v->household->block->code }}</td>
                            <td class="text-end">{{ $programme->money($v->value) }}</td>
                            <td class="text-end">{{ $programme->money($v->redemptions_sum_amount) }}</td>
                            <td class="text-end">{{ $programme->money(max(0, (float) $v->value - (float) $v->redemptions_sum_amount)) }}</td>
                            <td><x-badge :status="$v->status" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $vouchers->links() }}</div>
    @endif
</x-app-layout>
