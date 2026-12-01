<x-app-layout :title="$vendor->exists ? 'Edit '.$vendor->code : 'Register vendor'">
    <x-slot name="header">
        <h1>{{ $vendor->exists ? 'Edit vendor '.$vendor->code : 'Register vendor' }}</h1>
        <a href="{{ route('cash.vendors.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 720px">
        <form method="POST" action="{{ $vendor->exists ? route('cash.vendors.update', $vendor) : route('cash.vendors.store') }}" class="card-body">
            @csrf
            @if($vendor->exists) @method('PUT') @endif
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="code" class="form-label required">Code</label>
                    <input id="code" name="code" class="form-control" value="{{ old('code', $vendor->code) }}" required maxlength="20" placeholder="VND-01">
                </div>
                <div class="col-md-8">
                    <label for="name" class="form-label required">Shop name</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $vendor->name) }}" required maxlength="120">
                </div>
                <div class="col-md-6">
                    <label for="owner_name" class="form-label">Owner</label>
                    <input id="owner_name" name="owner_name" class="form-control" value="{{ old('owner_name', $vendor->owner_name) }}" maxlength="120">
                </div>
                <div class="col-md-6">
                    <label for="phone" class="form-label">Phone</label>
                    <input id="phone" name="phone" class="form-control" value="{{ old('phone', $vendor->phone) }}" maxlength="30">
                </div>
                <div class="col-md-6">
                    <label for="block_id" class="form-label">Block</label>
                    <select id="block_id" name="block_id" class="form-select">
                        <option value="">—</option>
                        @foreach($blocks as $b)
                            <option value="{{ $b->id }}" @selected(old('block_id', $vendor->block_id) == $b->id)>{{ $b->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes', $vendor->notes) }}</textarea>
                </div>
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $vendor->is_active))>
                    <label for="is_active" class="form-check-label">Active (may accept vouchers)</label>
                </div>
            </div>
            <div class="mt-4"><button class="btn btn-rg">Save</button></div>
        </form>
    </div>
</x-app-layout>
