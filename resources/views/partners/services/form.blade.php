<x-app-layout :title="$service->exists ? 'Edit service' : 'New service'">
    <x-slot name="header">
        <div>
            <h1>{{ $service->exists ? 'Edit '.$service->name : 'New service for '.$partner->name }}</h1>
            <div class="text-muted small">A service is one thing people can be sent to: a clinic, a legal aid desk, a child-friendly space. Choose every block it covers.</div>
        </div>
        <a href="{{ $service->exists ? route('partners.services.show', $service) : route('partners.show', $partner) }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 900px">
        <form method="POST" action="{{ $service->exists ? route('partners.services.update', $service) : route('partners.services.store', $partner) }}" class="card-body">
            @csrf
            @if($service->exists)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-8">
                    <label for="name" class="form-label required">Service name</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $service->name) }}" required minlength="3" maxlength="150">
                    <x-input-error for="name" />
                </div>
                <div class="col-md-4">
                    <label for="category" class="form-label required">Category</label>
                    <select id="category" name="category" class="form-select" required>
                        @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category', $service->category?->value) === $v)>{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label for="description" class="form-label">What it offers</label>
                    <textarea id="description" name="description" rows="3" class="form-control" maxlength="2000">{{ old('description', $service->description) }}</textarea>
                </div>
                <div class="col-md-6">
                    <label for="location" class="form-label">Where people go</label>
                    <input id="location" name="location" class="form-control" value="{{ old('location', $service->location) }}" maxlength="200" placeholder="e.g. Container clinic next to the B-03 water point">
                </div>
                <div class="col-md-6">
                    <label for="opening_hours" class="form-label">Opening hours</label>
                    <input id="opening_hours" name="opening_hours" class="form-control" value="{{ old('opening_hours', $service->opening_hours) }}" maxlength="120" placeholder="e.g. Sat–Thu 09:00–16:00">
                </div>
                <div class="col-md-3">
                    <label for="daily_capacity" class="form-label">People per day</label>
                    <input id="daily_capacity" type="number" name="daily_capacity" class="form-control" value="{{ old('daily_capacity', $service->daily_capacity) }}" min="1" max="5000" placeholder="unlimited">
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label required">Status</label>
                    <select id="status" name="status" class="form-select" required>
                        @foreach($statuses as $s)<option value="{{ $s->value }}" @selected(old('status', $service->status?->value) === $s->value)>{{ $s->label() }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="valid_from" class="form-label">Valid from</label>
                    <input id="valid_from" type="date" name="valid_from" class="form-control" value="{{ old('valid_from', $service->valid_from?->toDateString()) }}">
                </div>
                <div class="col-md-3">
                    <label for="valid_to" class="form-label">Valid to</label>
                    <input id="valid_to" type="date" name="valid_to" class="form-control" value="{{ old('valid_to', $service->valid_to?->toDateString()) }}">
                    <x-input-error for="valid_to" />
                </div>
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="referral_required" value="0">
                    <input id="referral_required" type="checkbox" name="referral_required" value="1" class="form-check-input" @checked(old('referral_required', $service->referral_required))>
                    <label for="referral_required" class="form-check-label">A referral from ReliefGrid staff is required (no walk-ins)</label>
                </div>
                <div class="col-12">
                    <label class="form-label required">Blocks covered</label>
                    <div class="row">
                        @foreach($blocks as $block)
                            <div class="col-md-4 form-check ms-1">
                                <input id="block_{{ $block->id }}" type="checkbox" name="block_ids[]" value="{{ $block->id }}" class="form-check-input" @checked(in_array($block->id, array_map('intval', (array) $selectedBlocks), true))>
                                <label for="block_{{ $block->id }}" class="form-check-label">{{ $block->display_name }}</label>
                            </div>
                        @endforeach
                    </div>
                    <x-input-error for="block_ids" />
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-rg">{{ $service->exists ? 'Save changes' : 'Add service' }}</button>
                <a href="{{ $service->exists ? route('partners.services.show', $service) : route('partners.show', $partner) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
