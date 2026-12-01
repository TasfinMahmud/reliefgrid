<x-app-layout title="Vendors">
    <x-slot name="header">
        <div>
            <h1>Registered vendors</h1>
            <div class="text-muted small">Shops that accept assistance vouchers and are paid through reconciled claims.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\Vendor::class)
                <a href="{{ route('cash.vendors.create') }}" class="btn btn-rg btn-sm">Register vendor</a>
            @endcan
            <a href="{{ route('cash.claims.index') }}" class="btn btn-outline-secondary btn-sm">Vendor claims</a>
        </div>
    </x-slot>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Code</th><th>Shop</th><th>Owner / phone</th><th>Block</th><th class="text-end">Redemptions</th><th class="text-end">Redeemed</th><th class="text-end">Not yet claimed</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($vendors as $v)
                    <tr>
                        <td class="fw-semibold">{{ $v->code }}</td>
                        <td>{{ $v->name }}</td>
                        <td class="small">{{ $v->owner_name ?? '—' }}<div class="text-muted">{{ $v->phone }}</div></td>
                        <td>{{ $v->block?->code ?? '—' }}</td>
                        <td class="text-end">{{ $v->redemptions_count }}</td>
                        <td class="text-end">BDT {{ number_format((float) $v->redemptions_sum_amount, 2) }}</td>
                        <td class="text-end">
                            @if($v->unclaimed['count'])
                                BDT {{ number_format($v->unclaimed['total'], 2) }} <span class="small text-muted">({{ $v->unclaimed['count'] }})</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td>@if($v->is_active)<span class="badge bg-success">Active</span>@else<span class="badge bg-secondary">Suspended</span>@endif</td>
                        <td class="text-end text-nowrap">
                            @can('update', $v)
                                <a href="{{ route('cash.vendors.edit', $v) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">No vendors registered.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
