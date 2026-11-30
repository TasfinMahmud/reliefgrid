<x-app-layout title="Distribution points">
    <x-slot name="header">
        <div>
            <h1>Distribution points</h1>
            <div class="text-muted small">Places where households collect their entitlements.</div>
        </div>
        <div class="d-flex gap-2">
            @can('create', \App\Models\DistributionPoint::class)
                <a href="{{ route('distribution.points.create') }}" class="btn btn-rg btn-sm">New point</a>
            @endcan
            <a href="{{ route('distribution.sessions.index') }}" class="btn btn-outline-secondary btn-sm">Sessions</a>
        </div>
    </x-slot>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light"><tr><th>Code</th><th>Name</th><th>Block</th><th>Default warehouse</th><th class="text-end">Sessions</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($points as $point)
                    <tr>
                        <td class="fw-semibold">{{ $point->code }}</td>
                        <td>{{ $point->name }}</td>
                        <td>{{ $point->block?->display_name ?? '—' }}</td>
                        <td>{{ $point->warehouse?->code ?? '—' }}</td>
                        <td class="text-end">{{ $point->sessions_count }}</td>
                        <td>@if($point->is_active)<span class="badge bg-success">Active</span>@else<span class="badge bg-secondary">Inactive</span>@endif</td>
                        <td class="text-end">
                            @can('update', $point)
                                <a href="{{ route('distribution.points.edit', $point) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">No distribution points yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
