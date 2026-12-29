<x-app-layout title="Vendor claims">
    <x-slot name="header">
        <div>
            <h1>Vendor claims</h1>
            <div class="text-muted small">Vendors are paid in batches, reconciled against the redemptions recorded in ReliefGrid.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\VendorClaim::class)
                <a href="{{ route('cash.claims.create') }}" class="btn btn-rg btn-sm">Submit claim</a>
            @endcan
            <a href="{{ route('cash.vendors.index') }}" class="btn btn-outline-secondary btn-sm">Vendors</a>
        </div>
    </x-slot>

    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-4">
            <select aria-label="Status" name="status" class="form-select">
                <option value="">Any status</option>
                @foreach($statuses as $s)
                    <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100">Filter</button></div>
    </form>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Claim</th><th>Vendor</th><th>Period</th><th class="text-end">Redemptions</th><th class="text-end">Claimed</th><th class="text-end">Verified</th><th class="text-end">Difference</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($claims as $c)
                    <tr>
                        <td><a href="{{ route('cash.claims.show', $c) }}" class="fw-semibold">{{ $c->code }}</a><div class="small text-muted">{{ $c->submitted_at->format('d M Y') }}</div></td>
                        <td>{{ $c->vendor->display_name }}</td>
                        <td class="small text-nowrap">{{ $c->period_from?->format('d M') ?? '…' }} – {{ $c->period_to->format('d M Y') }}</td>
                        <td class="text-end">{{ $c->redemption_count }}</td>
                        <td class="text-end">BDT {{ number_format((float) $c->claimed_amount, 2) }}</td>
                        <td class="text-end">BDT {{ number_format((float) $c->verified_amount, 2) }}</td>
                        <td class="text-end {{ abs((float) $c->difference) >= 0.01 ? 'text-danger fw-semibold' : 'text-success' }}">{{ (float) $c->difference > 0 ? '+' : '' }}{{ number_format((float) $c->difference, 2) }}</td>
                        <td><x-badge :status="$c->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No claims yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $claims->links() }}</div>
</x-app-layout>
