<x-app-layout title="Partner organisations">
    <x-slot name="header">
        <div>
            <h1>Partner organisations</h1>
            <div class="text-muted small">Agencies and groups that run services in the camp, with their focal points.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('partners.services.index') }}" class="btn btn-outline-secondary btn-sm">Service directory</a>
            @can('create', \App\Models\Partner::class)
                <a href="{{ route('partners.create') }}" class="btn btn-rg btn-sm">Add partner</a>
            @endcan
        </div>
    </x-slot>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Partner</th><th>Type</th><th>Focal point</th><th class="text-end">Active services</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($partners as $p)
                    <tr>
                        <td><a href="{{ route('partners.show', $p) }}" class="fw-semibold">{{ $p->name }}</a> <span class="small text-muted">{{ $p->code }}</span></td>
                        <td>{{ $p->typeLabel() }}</td>
                        <td class="small">{{ $p->focal_name ?? '—' }}@if($p->focal_phone) · {{ $p->focal_phone }}@endif</td>
                        <td class="text-end">{{ $p->active_services_count }} <span class="text-muted small">/ {{ $p->services_count }}</span></td>
                        <td>@if($p->is_active)<span class="badge bg-success">Active</span>@else<span class="badge bg-secondary">Inactive</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-muted">No partners yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
