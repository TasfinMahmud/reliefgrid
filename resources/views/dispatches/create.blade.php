<x-app-layout title="Plan dispatch">
    <x-slot name="header">
        <h1>Plan a dispatch</h1>
        <a href="{{ route('dispatches.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 820px">
        <form method="POST" action="{{ route('dispatches.store') }}" class="card-body">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="warehouse_id" class="form-label required">From warehouse</label>
                    <select id="warehouse_id" name="warehouse_id" class="form-select" required>
                        <option value="">Choose…</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w->id }}" @selected(old('warehouse_id') == $w->id)>{{ $w->code }} · {{ $w->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="planned_for" class="form-label required">Planned for</label>
                    <input id="planned_for" type="date" name="planned_for" class="form-control" value="{{ old('planned_for', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-6">
                    <label for="destination_block_id" class="form-label required">Destination block</label>
                    <select id="destination_block_id" name="destination_block_id" class="form-select" required>
                        <option value="">Choose…</option>
                        @foreach($blocks as $b)
                            <option value="{{ $b->id }}" @selected(old('destination_block_id') == $b->id)>{{ $b->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="destination_point" class="form-label required">Distribution point / drop-off</label>
                    <input id="destination_point" name="destination_point" class="form-control" value="{{ old('destination_point') }}" required maxlength="120" list="point-suggestions" placeholder="e.g. DP-2 Riverside">
                    <datalist id="point-suggestions">
                        @foreach($pointSuggestions as $p)<option value="{{ $p }}">@endforeach
                    </datalist>
                </div>
                <div class="col-md-6">
                    <label for="vehicle_id" class="form-label">Vehicle</label>
                    <select id="vehicle_id" name="vehicle_id" class="form-select">
                        <option value="">Assign later</option>
                        @foreach($vehicles as $v)
                            <option value="{{ $v->id }}" @selected(old('vehicle_id') == $v->id)>{{ $v->display_name }}{{ $v->driver_name ? ' – '.$v->driver_name : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="mt-4"><button class="btn btn-rg">Plan dispatch</button> <span class="small text-muted ms-2">You add the items on the next screen.</span></div>
        </form>
    </div>
</x-app-layout>
