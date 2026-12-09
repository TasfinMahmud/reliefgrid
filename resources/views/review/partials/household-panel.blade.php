{{-- Feature 4 – panel on the household page: live look-alikes plus any stored review flags --}}
@php($canReview = auth()->user()->can('viewAny', \App\Models\ReviewFlag::class))
@php($flags = $canReview ? \App\Models\ReviewFlag::involving($household)->with(['household', 'relatedHousehold'])->orderByDesc('detected_at')->get() : collect())
@php($matches = $household->isActive() ? app(\App\Services\DuplicateDetectionService::class)->matchesFor($household->only(['head_name', 'phone', 'block_id', 'shelter_number', 'head_age', 'household_size']), $household->id, 3) : collect())
@if($matches->isNotEmpty() || $flags->isNotEmpty())
    <div class="card shadow-sm mb-4 border-warning">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Duplicate check</span>
            @if($canReview)<a href="{{ route('review.index') }}" class="small">Review queue</a>@endif
        </div>
        <ul class="list-group list-group-flush small">
            @foreach($matches as $m)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between">
                        <span>Looks like <a href="{{ route('households.show', $m['household']) }}" class="fw-semibold">{{ $m['household']->code }}</a> · {{ $m['household']->head_name }}</span>
                        <span class="badge bg-warning text-dark">{{ $m['score'] }}</span>
                    </div>
                    <div class="text-muted">@foreach($m['signals'] as $s){{ $s['signal'] }}@if(! $loop->last), @endif @endforeach</div>
                </li>
            @endforeach
            @foreach($flags as $flag)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <a href="{{ route('review.show', $flag) }}">{{ $flag->type->label() }}@if($flag->isDuplicate()) with {{ $flag->household_id === $household->id ? $flag->relatedHousehold->code : $flag->household->code }}@else: {{ $flag->signals[0]['signal'] ?? '' }}@endif</a>
                    <x-badge :status="$flag->status" />
                </li>
            @endforeach
        </ul>
    </div>
@endif
