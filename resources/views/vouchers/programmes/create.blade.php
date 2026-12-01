<x-app-layout title="New voucher programme">
    <x-slot name="header">
        <h1>New voucher programme</h1>
        <a href="{{ route('cash.programmes.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    @if($cycles->isEmpty())
        <div class="alert alert-warning">There is no active assistance cycle. Vouchers go to the households entitled in an active cycle.</div>
    @endif

    <div class="card shadow-sm" style="max-width: 820px">
        <form method="POST" action="{{ route('cash.programmes.store') }}" class="card-body">
            @csrf
            <div class="row g-3">
                <div class="col-md-7">
                    <label for="name" class="form-label required">Name</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name') }}" required maxlength="150" placeholder="e.g. December fresh-food voucher">
                </div>
                <div class="col-md-5">
                    <label for="assistance_cycle_id" class="form-label required">Entitled households from</label>
                    <select id="assistance_cycle_id" name="assistance_cycle_id" class="form-select" required>
                        @foreach($cycles as $c)
                            <option value="{{ $c->id }}" @selected(old('assistance_cycle_id') == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12"><div class="fw-semibold">Value rule (BDT)</div><div class="form-text mt-0">Voucher value = base + per member × household size, capped at the maximum.</div></div>
                <div class="col-md-4">
                    <label for="base_value" class="form-label required">Base value</label>
                    <input id="base_value" type="number" step="0.01" min="0" name="base_value" class="form-control" value="{{ old('base_value', 300) }}" required>
                </div>
                <div class="col-md-4">
                    <label for="per_member_value" class="form-label required">Per member</label>
                    <input id="per_member_value" type="number" step="0.01" min="0" name="per_member_value" class="form-control" value="{{ old('per_member_value', 150) }}" required>
                </div>
                <div class="col-md-4">
                    <label for="max_value" class="form-label">Maximum</label>
                    <input id="max_value" type="number" step="0.01" min="1" name="max_value" class="form-control" value="{{ old('max_value', 1500) }}">
                </div>
                <div class="col-md-6">
                    <label for="valid_from" class="form-label required">Valid from</label>
                    <input id="valid_from" type="date" name="valid_from" class="form-control" value="{{ old('valid_from', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-6">
                    <label for="valid_until" class="form-label required">Valid until</label>
                    <input id="valid_until" type="date" name="valid_until" class="form-control" value="{{ old('valid_until', now()->addDays(21)->toDateString()) }}" required>
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="mt-4"><button class="btn btn-rg" @disabled($cycles->isEmpty())>Create draft</button> <span class="small text-muted ms-2">You will see who receives what before issuing.</span></div>
        </form>
    </div>
</x-app-layout>
