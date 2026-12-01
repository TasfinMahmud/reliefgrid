{{-- Feature 16 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Vendor claims to settle</span>
        <a href="{{ route('cash.claims.index') }}" class="small">All claims</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Claim</th><th>Vendor</th><th class="text-end">Verified</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($claims as $c)
                <tr>
                    <td><a href="{{ route('cash.claims.show', $c) }}">{{ $c->code }}</a></td>
                    <td>{{ $c->vendor->name }}</td>
                    <td class="text-end">BDT {{ number_format((float) $c->verified_amount, 2) }}</td>
                    <td><x-badge :status="$c->status" /></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">No open vendor claims.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
