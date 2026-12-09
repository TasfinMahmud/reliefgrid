<x-app-layout :title="$partner->name">
    <x-slot name="header">
        <div>
            <h1>{{ $partner->name }} @unless($partner->is_active)<span class="badge bg-secondary align-middle fs-6">Inactive</span>@endunless</h1>
            <div class="text-muted small">{{ $partner->code }} · {{ $partner->typeLabel() }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('create', \App\Models\PartnerService::class)
                <a href="{{ route('partners.services.create', $partner) }}" class="btn btn-rg btn-sm">Add service</a>
            @endcan
            @can('update', $partner)
                <a href="{{ route('partners.edit', $partner) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
            @endcan
            <a href="{{ route('partners.index') }}" class="btn btn-outline-secondary btn-sm">All partners</a>
        </div>
    </x-slot>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Focal point</div>
                <div class="card-body small">
                    <dl class="row mb-0">
                        <dt class="col-4">Name</dt><dd class="col-8">{{ $partner->focal_name ?? '—' }}</dd>
                        <dt class="col-4">Phone</dt><dd class="col-8">{{ $partner->focal_phone ?? '—' }}</dd>
                        <dt class="col-4">Email</dt><dd class="col-8">{{ $partner->focal_email ?? '—' }}</dd>
                        <dt class="col-4">Notes</dt><dd class="col-8">{{ $partner->notes ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Services ({{ $partner->services->count() }})</div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Service</th><th>Category</th><th>Blocks</th><th>Access</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($partner->services as $s)
                            <tr>
                                <td><a href="{{ route('partners.services.show', $s) }}">{{ $s->name }}</a> <span class="small text-muted">{{ $s->code }}</span></td>
                                <td><x-badge :status="$s->category" /></td>
                                <td class="small">{{ $s->blocks->pluck('code')->implode(', ') ?: '—' }}</td>
                                <td class="small">{{ $s->referral_required ? 'Referral' : 'Walk-in' }}</td>
                                <td><x-badge :status="$s->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">No services recorded for this partner yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
