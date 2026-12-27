<x-app-layout title="Fuel monitoring">
    <x-slot name="header">
        <div>
            <h1>Overdue, due and early refills</h1>
            <div class="text-muted small">Overdue households may have gone back to firewood; repeated early refills may mean the gas is resold. Both deserve a visit.</div>
        </div>
        <a href="{{ route('fuel.index') }}" class="btn btn-outline-secondary btn-sm">All enrolments</a>
    </x-slot>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold text-danger">Overdue ({{ $overdue->count() }})</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Household</th><th>Block</th><th class="text-end">Interval</th><th class="text-end">Days since full cylinder</th></tr></thead>
                        <tbody>
                        @forelse($overdue as $e)
                            <tr><td><a href="{{ route('fuel.show', $e) }}">{{ $e->household->code }}</a> <span class="small text-muted">{{ $e->household->head_name }}</span></td><td>{{ $e->block->code }}</td><td class="text-end">{{ $e->refill_interval_days }} d</td><td class="text-end text-danger fw-semibold">{{ $e->daysSinceLastFill() }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Nobody is overdue.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Due within {{ config('fuel.due_soon_days') }} days ({{ $dueSoon->count() }})</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Household</th><th>Block</th><th>Due</th></tr></thead>
                        <tbody>
                        @forelse($dueSoon as $e)
                            <tr><td><a href="{{ route('fuel.show', $e) }}">{{ $e->household->code }}</a> <span class="small text-muted">{{ $e->household->head_name }}</span></td><td>{{ $e->block->code }}</td><td class="small">{{ $e->nextRefillDue()->format('d M Y') }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">No refill due this week.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Early refills to review ({{ $review->count() }})</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Household</th><th>Block</th><th class="text-end">Early / total refills</th></tr></thead>
                        <tbody>
                        @forelse($review as $e)
                            <tr><td><a href="{{ route('fuel.show', $e) }}">{{ $e->household->code }}</a> <span class="small text-muted">{{ $e->household->head_name }}</span></td><td>{{ $e->block->code }}</td><td class="text-end"><span class="badge bg-warning text-dark">{{ $e->early_refill_count }}</span> / {{ $e->refill_count }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">No household has more than {{ config('fuel.max_early_refills_before_review') }} early refills.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Safety check due ({{ $safety->count() }})</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead class="table-light"><tr><th>Household</th><th>Block</th><th>Last check</th></tr></thead>
                        <tbody>
                        @forelse($safety as $e)
                            <tr><td><a href="{{ route('fuel.show', $e) }}">{{ $e->household->code }}</a></td><td>{{ $e->block->code }}</td><td class="small">{{ ($e->last_safety_check_at ?? $e->enrolled_at)->format('d M Y') }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-muted">All stoves checked within {{ config('fuel.safety_check_days') }} days.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
