<x-app-layout title="Open distribution session">
    <x-slot name="header">
        <h1>Open a distribution session</h1>
        <a href="{{ route('distribution.sessions.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    @if($cycles->isEmpty())
        <div class="alert alert-warning">There is no active assistance cycle. A coordinator must activate a cycle before distribution can start.</div>
    @endif

    <div class="card shadow-sm" style="max-width: 760px">
        <form method="POST" action="{{ route('distribution.sessions.store') }}" class="card-body"
              x-data="{ points: @js($points->mapWithKeys(fn ($p) => [$p->id => $p->warehouse_id])), warehouse: '{{ old('warehouse_id') }}' }">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="distribution_point_id" class="form-label required">Distribution point</label>
                    <select id="distribution_point_id" name="distribution_point_id" class="form-select" required
                            x-on:change="if (points[$event.target.value]) warehouse = String(points[$event.target.value])">
                        <option value="">Choose…</option>
                        @foreach($points as $p)
                            <option value="{{ $p->id }}" @selected(old('distribution_point_id') == $p->id)>{{ $p->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="session_date" class="form-label required">Date</label>
                    <input id="session_date" type="date" name="session_date" class="form-control" value="{{ old('session_date', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-6">
                    <label for="assistance_cycle_id" class="form-label required">Assistance cycle</label>
                    <select id="assistance_cycle_id" name="assistance_cycle_id" class="form-select" required>
                        @foreach($cycles as $c)
                            <option value="{{ $c->id }}" @selected(old('assistance_cycle_id') == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Only active (approved) cycles can be distributed.</div>
                </div>
                <div class="col-md-6">
                    <label for="warehouse_id" class="form-label required">Issue stock from</label>
                    <select id="warehouse_id" name="warehouse_id" class="form-select" required x-model="warehouse">
                        <option value="">Choose…</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w->id }}">{{ $w->code }} · {{ $w->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Every handover writes an <em>issue</em> entry to this warehouse's stock ledger (first-expiry-first-out).</div>
                </div>
            </div>
            <div class="mt-4"><button class="btn btn-rg" @disabled($cycles->isEmpty())>Open session</button></div>
        </form>
    </div>
</x-app-layout>
