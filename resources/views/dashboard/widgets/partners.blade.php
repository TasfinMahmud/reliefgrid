{{-- Feature 8 dashboard panel --}}
<div class="card shadow-sm h-100">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Service coverage gaps</span>
        <a href="{{ route('partners.services.map') }}" class="small">Coverage map</a>
    </div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th>Block</th><th>Missing core services</th><th class="text-end">Services</th></tr></thead>
            <tbody>
            @forelse($gaps as $row)
                <tr>
                    <td><span class="fw-semibold">{{ $row['block']->code }}</span> <span class="small text-muted">{{ $row['block']->name }}</span></td>
                    <td>@foreach($row['gaps'] as $gap)<span class="badge {{ $gap->badgeClass() }} fw-normal">{{ $gap->label() }}</span> @endforeach</td>
                    <td class="text-end">{{ $row['total'] }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="text-muted">Every block can reach all core services.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
