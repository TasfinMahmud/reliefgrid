<x-app-layout title="Record rainfall">
    <x-slot name="header">
        <div>
            <h1>Record rainfall</h1>
            <div class="text-muted small">One reading per block per day (24-hour total from the rain gauge). Saving rescores the blocks.</div>
        </div>
        <a href="{{ route('risk.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 760px">
        <form method="POST" action="{{ route('risk.rainfall.store') }}" class="card-body">
            @csrf
            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <label for="reading_date" class="form-label required">Date</label>
                    <input id="reading_date" type="date" name="reading_date" class="form-control" value="{{ old('reading_date', $date->toDateString()) }}" max="{{ now()->toDateString() }}" required
                           onchange="window.location='{{ route('risk.rainfall') }}?date='+this.value">
                </div>
                <div class="col-md-4">
                    <label for="source" class="form-label required">Source</label>
                    <select id="source" name="source" class="form-select">
                        <option value="gauge">Rain gauge</option>
                        <option value="manual">Manual estimate</option>
                    </select>
                </div>
            </div>
            <table class="table table-sm align-middle">
                <thead class="table-light"><tr><th>Block</th><th style="width: 12rem">Rainfall (mm)</th></tr></thead>
                <tbody>
                @foreach($blocks as $b)
                    <tr>
                        <td>{{ $b->display_name }}</td>
                        <td><input type="number" name="rainfall[{{ $b->id }}]" step="0.1" min="0" max="1000" class="form-control form-control-sm" value="{{ old('rainfall.'.$b->id, $existing[$b->id] ?? '') }}" placeholder="—"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <button class="btn btn-rg">Save readings</button>
        </form>
    </div>
</x-app-layout>
