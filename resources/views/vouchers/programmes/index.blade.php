<x-app-layout title="Voucher programmes">
    <x-slot name="header">
        <div>
            <h1>Voucher programmes</h1>
            <div class="text-muted small">Value vouchers issued to the households entitled in an assistance cycle.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\VoucherProgramme::class)
                <a href="{{ route('cash.programmes.create') }}" class="btn btn-rg btn-sm">New programme</a>
            @endcan
            @can('redeem', \App\Models\Voucher::class)
                <a href="{{ route('cash.redeem') }}" class="btn btn-outline-secondary btn-sm">Redeem a voucher</a>
            @endcan
        </div>
    </x-slot>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Programme</th><th>Cycle</th><th>Valid</th><th class="text-end">Vouchers</th><th class="text-end">Value</th><th class="text-end">Redeemed</th><th style="width: 12%">Redemption</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($programmes as $p)
                    @php($rate = $p->totals['value'] > 0 ? round(100 * $p->totals['redeemed'] / $p->totals['value']) : 0)
                    <tr>
                        <td><a href="{{ route('cash.programmes.show', $p) }}" class="fw-semibold">{{ $p->code }}</a><div class="small">{{ $p->name }}</div></td>
                        <td class="small">{{ $p->cycle->name }}</td>
                        <td class="small text-nowrap">{{ $p->valid_from->format('d M') }} – {{ $p->valid_until->format('d M Y') }}</td>
                        <td class="text-end">{{ $p->totals['vouchers'] }}</td>
                        <td class="text-end">{{ $p->money($p->totals['value']) }}</td>
                        <td class="text-end">{{ $p->money($p->totals['redeemed']) }}</td>
                        <td><div class="progress" style="height: 8px" title="{{ $rate }}%"><div class="progress-bar bg-success" style="width: {{ $rate }}%"></div></div><div class="small text-muted">{{ $rate }}%</div></td>
                        <td><x-badge :status="$p->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No voucher programmes yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
