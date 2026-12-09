<x-app-layout :title="$service->name">
    <x-slot name="header">
        <div>
            <h1>{{ $service->name }} <x-badge :status="$service->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">{{ $service->code }} · <x-badge :status="$service->category" /> · run by <a href="{{ route('partners.show', $service->partner) }}">{{ $service->partner->name }}</a></div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if(\Illuminate\Support\Facades\Route::has('referrals.create') && $service->isActive())
                @can('create', \App\Models\Referral::class)
                    <a href="{{ route('referrals.create', ['service' => $service->id]) }}" class="btn btn-rg btn-sm">Refer someone here</a>
                @endcan
            @endif
            @can('update', $service)
                <a href="{{ route('partners.services.edit', $service) }}" class="btn btn-outline-secondary btn-sm">Edit</a>
                @if($service->status === \App\Enums\ServiceStatus::Active)
                    <x-confirm-form :action="route('partners.services.status', $service)" confirm="Suspend this service? It disappears from the directory and referrals until it is reactivated.">
                        <input type="hidden" name="status" value="suspended"><button class="btn btn-outline-warning btn-sm">Suspend</button>
                    </x-confirm-form>
                @else
                    <x-confirm-form :action="route('partners.services.status', $service)" confirm="Reactivate this service?">
                        <input type="hidden" name="status" value="active"><button class="btn btn-outline-success btn-sm">Reactivate</button>
                    </x-confirm-form>
                @endif
            @endcan
            <a href="{{ route('partners.services.index') }}" class="btn btn-outline-secondary btn-sm">Directory</a>
        </div>
    </x-slot>

    @unless($service->isActive())
        <div class="alert alert-warning">This service is not accepting people right now ({{ $service->status->label() }}@if($service->valid_to && $service->valid_to->isPast()), validity ended {{ $service->valid_to->format('d M Y') }}@endif@unless($service->partner->is_active), partner inactive@endunless).</div>
    @endunless

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Service details</div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-4">What</dt><dd class="col-8">{{ $service->description ?? '—' }}</dd>
                        <dt class="col-4">Where</dt><dd class="col-8">{{ $service->location ?? '—' }}</dd>
                        <dt class="col-4">When</dt><dd class="col-8">{{ $service->opening_hours ?? '—' }}</dd>
                        <dt class="col-4">Blocks covered</dt><dd class="col-8">{{ $service->blocks->map->display_name->implode(', ') ?: '—' }}</dd>
                        <dt class="col-4">Capacity</dt><dd class="col-8">{{ $service->daily_capacity ? $service->daily_capacity.' people per day' : 'not limited' }}</dd>
                        <dt class="col-4">Access</dt><dd class="col-8">{{ $service->referral_required ? 'Referral required' : 'Walk-in (referral optional)' }}</dd>
                        <dt class="col-4">Valid</dt><dd class="col-8">{{ $service->valid_from?->format('d M Y') ?? 'open start' }} – {{ $service->valid_to?->format('d M Y') ?? 'open end' }}</dd>
                        <dt class="col-4">Last updated</dt><dd class="col-8">{{ $service->updated_at->format('d M Y') }} by {{ $service->updatedBy?->name ?? '—' }}</dd>
                    </dl>
                </div>
            </div>
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Partner focal point</div>
                <div class="card-body small">
                    <div class="fw-semibold">{{ $service->partner->name }} <span class="text-muted fw-normal">({{ $service->partner->typeLabel() }})</span></div>
                    <div>{{ $service->partner->focal_name ?? '—' }} · {{ $service->partner->focal_phone ?? '—' }} · {{ $service->partner->focal_email ?? '—' }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Recent referrals to this service</div>
                @if($referrals->isEmpty())
                    <div class="card-body small text-muted">{{ \Illuminate\Support\Facades\Route::has('referrals.index') ? 'No referrals yet.' : 'Referral tracking (Feature 9) is not installed.' }}</div>
                @else
                    <ul class="list-group list-group-flush small">
                        @foreach($referrals as $r)
                            <li class="list-group-item d-flex justify-content-between">
                                <span><a href="{{ route('referrals.show', $r) }}">{{ $r->code }}</a> · {{ $r->person_name }} <span class="text-muted">{{ $r->referred_at->format('d M') }}</span></span>
                                <x-badge :status="$r->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
