<x-app-layout :title="$partner->exists ? 'Edit partner' : 'Add partner'">
    <x-slot name="header">
        <h1>{{ $partner->exists ? 'Edit '.$partner->name : 'Add a partner organisation' }}</h1>
        <a href="{{ $partner->exists ? route('partners.show', $partner) : route('partners.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 760px">
        <form method="POST" action="{{ $partner->exists ? route('partners.update', $partner) : route('partners.store') }}" class="card-body">
            @csrf
            @if($partner->exists)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-8">
                    <label for="name" class="form-label required">Organisation</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $partner->name) }}" required minlength="2" maxlength="120">
                    <x-input-error for="name" />
                </div>
                <div class="col-md-4">
                    <label for="type" class="form-label required">Type</label>
                    <select id="type" name="type" class="form-select" required>
                        @foreach($types as $v => $l)<option value="{{ $v }}" @selected(old('type', $partner->type) === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="focal_name" class="form-label">Focal person</label>
                    <input id="focal_name" name="focal_name" class="form-control" value="{{ old('focal_name', $partner->focal_name) }}" maxlength="120">
                </div>
                <div class="col-md-4">
                    <label for="focal_phone" class="form-label">Phone</label>
                    <input id="focal_phone" name="focal_phone" class="form-control" value="{{ old('focal_phone', $partner->focal_phone) }}" maxlength="30">
                    <x-input-error for="focal_phone" />
                </div>
                <div class="col-md-4">
                    <label for="focal_email" class="form-label">Email</label>
                    <input id="focal_email" type="email" name="focal_email" class="form-control" value="{{ old('focal_email', $partner->focal_email) }}" maxlength="120">
                    <x-input-error for="focal_email" />
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes', $partner->notes) }}</textarea>
                </div>
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $partner->is_active))>
                    <label for="is_active" class="form-check-label">Active (its services can receive referrals)</label>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">{{ $partner->exists ? 'Save changes' : 'Add partner' }}</button>
                <a href="{{ $partner->exists ? route('partners.show', $partner) : route('partners.index') }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
