<x-app-layout title="Check before registering">
    <x-slot name="header">
        <div>
            <h1>Check before registering</h1>
            <div class="text-muted small">Type what the family tells you at the desk. Active households that look like the same family are listed with the reasons, so a second card is not issued by mistake.</div>
        </div>
        <a href="{{ route('households.create') }}" class="btn btn-outline-secondary btn-sm">Register household</a>
    </x-slot>

    <div class="card shadow-sm mb-4">
        <form method="GET" action="{{ route('review.check') }}" class="card-body row g-3">
            <div class="col-md-4">
                <label for="head_name" class="form-label">Head of household</label>
                <input id="head_name" name="head_name" class="form-control" value="{{ $input['head_name'] ?? '' }}" maxlength="120" autofocus>
            </div>
            <div class="col-md-3">
                <label for="phone" class="form-label">Phone</label>
                <input id="phone" name="phone" class="form-control" value="{{ $input['phone'] ?? '' }}" maxlength="30" placeholder="01XXXXXXXXX">
            </div>
            <div class="col-md-3">
                <label for="block_id" class="form-label">Block</label>
                <select id="block_id" name="block_id" class="form-select">
                    <option value="">Any</option>
                    @foreach($blocks as $block)
                        <option value="{{ $block->id }}" @selected((string) ($input['block_id'] ?? '') === (string) $block->id)>{{ $block->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="shelter_number" class="form-label">Shelter</label>
                <input id="shelter_number" name="shelter_number" class="form-control" value="{{ $input['shelter_number'] ?? '' }}" maxlength="30">
            </div>
            <div class="col-md-2">
                <label for="head_age" class="form-label">Age of head</label>
                <input id="head_age" type="number" name="head_age" class="form-control" value="{{ $input['head_age'] ?? '' }}" min="1" max="120">
            </div>
            <div class="col-md-2">
                <label for="household_size" class="form-label">Household size</label>
                <input id="household_size" type="number" name="household_size" class="form-control" value="{{ $input['household_size'] ?? '' }}" min="1" max="60">
            </div>
            <div class="col-md-8 d-flex align-items-end gap-2">
                <button class="btn btn-rg">Check</button>
                <a href="{{ route('review.check') }}" class="btn btn-outline-secondary">Clear</a>
            </div>
        </form>
    </div>

    @if($searched)
        @if($matches->isEmpty())
            <div class="alert alert-success">No active household looks like this one (score below {{ config('duplicates.threshold') }}). You can register it.
                @can('create', \App\Models\Household::class)
                    <a href="{{ route('households.create') }}" class="alert-link">Register now</a>.
                @endcan
            </div>
        @else
            <div class="alert alert-warning">{{ $matches->count() }} active household(s) look like this family. Ask for the existing card before registering again.</div>
            <div class="card shadow-sm">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Household</th><th>Head</th><th>Phone</th><th>Block / shelter</th><th class="text-end">Size</th><th>Why</th><th class="text-end">Score</th></tr></thead>
                        <tbody>
                        @foreach($matches as $m)
                            @php($h = $m['household'])
                            <tr>
                                <td><a href="{{ route('households.show', $h) }}" class="fw-semibold">{{ $h->code }}</a></td>
                                <td>{{ $h->head_name }}@if($h->head_age) <span class="text-muted small">({{ $h->head_age }})</span>@endif</td>
                                <td>{{ $h->phone ?? '—' }}</td>
                                <td>{{ $h->block->code }}{{ $h->shelter_number ? ' · '.$h->shelter_number : '' }}</td>
                                <td class="text-end">{{ $h->household_size }}</td>
                                <td class="small">@foreach($m['signals'] as $s)<span class="badge bg-light text-dark border fw-normal">{{ $s['signal'] }} +{{ $s['points'] }}</span> @endforeach</td>
                                <td class="text-end fw-semibold">{{ $m['score'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</x-app-layout>
