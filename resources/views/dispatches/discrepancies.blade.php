@php($fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'))
<x-app-layout title="Delivery discrepancies">
    <x-slot name="header">
        <div>
            <h1>Delivery discrepancies</h1>
            <div class="text-muted small">Created automatically when the quantity received differs from the quantity dispatched.</div>
        </div>
        <a href="{{ route('dispatches.index') }}" class="btn btn-outline-secondary btn-sm">Dispatches</a>
    </x-slot>

    <ul class="nav nav-pills mb-3">
        @foreach(['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All'] as $value => $label)
            <li class="nav-item"><a class="nav-link {{ $status === $value ? 'active' : '' }}" href="{{ route('dispatches.discrepancies', ['status' => $value]) }}">{{ $label }}</a></li>
        @endforeach
    </ul>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Dispatch</th><th>Delivered</th><th>Item</th><th class="text-end">Sent</th><th class="text-end">Received</th><th class="text-end">Difference</th><th>Status</th><th style="width: 30%">Resolution</th></tr></thead>
                <tbody>
                @forelse($discrepancies as $d)
                    <tr>
                        <td><a href="{{ route('dispatches.show', $d->dispatch) }}">{{ $d->dispatch->code }}</a><div class="small text-muted">{{ $d->dispatch->destinationBlock->code }} · {{ $d->dispatch->vehicle?->registration_number }}</div></td>
                        <td class="small text-nowrap">{{ $d->dispatch->delivered_at?->format('d M Y') }}</td>
                        <td>{{ $d->item->name }} <span class="badge {{ $d->type === 'shortage' ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $d->type }}</span></td>
                        <td class="text-end">{{ $fmt($d->dispatched_quantity) }}</td>
                        <td class="text-end">{{ $fmt($d->received_quantity) }}</td>
                        <td class="text-end fw-semibold">{{ (float) $d->difference > 0 ? '+' : '' }}{{ $fmt($d->difference) }} {{ $d->item->unit }}</td>
                        <td><x-badge :status="$d->status" /></td>
                        <td class="small">
                            @if($d->resolution_note){{ $d->resolution_note }}<div class="text-muted">{{ $d->resolvedBy?->name }} · {{ $d->resolved_at?->format('d M Y') }}</div>@endif
                            @can('resolve', $d)
                                <form method="POST" action="{{ route('dispatches.discrepancies.resolve', $d) }}" class="d-flex gap-1">
                                    @csrf
                                    <input name="resolution_note" class="form-control form-control-sm" placeholder="e.g. 2 bags damaged in transit – written off" required minlength="10">
                                    <button class="btn btn-outline-success btn-sm">Resolve</button>
                                </form>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">No discrepancies.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $discrepancies->links() }}</div>
</x-app-layout>
