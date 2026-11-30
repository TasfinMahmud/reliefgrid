<x-app-layout :title="$point->exists ? 'Edit '.$point->code : 'New distribution point'">
    <x-slot name="header">
        <h1>{{ $point->exists ? 'Edit '.$point->code : 'New distribution point' }}</h1>
        <a href="{{ route('distribution.points.index') }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </x-slot>

    <div class="card shadow-sm" style="max-width: 720px">
        <form method="POST" action="{{ $point->exists ? route('distribution.points.update', $point) : route('distribution.points.store') }}" class="card-body">
            @csrf
            @if($point->exists) @method('PUT') @endif
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="code" class="form-label required">Code</label>
                    <input id="code" name="code" class="form-control" value="{{ old('code', $point->code) }}" required maxlength="20" placeholder="DP-1">
                </div>
                <div class="col-md-8">
                    <label for="name" class="form-label required">Name</label>
                    <input id="name" name="name" class="form-control" value="{{ old('name', $point->name) }}" required maxlength="120">
                </div>
                <div class="col-md-6">
                    <label for="block_id" class="form-label">Block</label>
                    <select id="block_id" name="block_id" class="form-select">
                        <option value="">—</option>
                        @foreach($blocks as $b)
                            <option value="{{ $b->id }}" @selected(old('block_id', $point->block_id) == $b->id)>{{ $b->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label for="warehouse_id" class="form-label">Default supplying warehouse</label>
                    <select id="warehouse_id" name="warehouse_id" class="form-select">
                        <option value="">—</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w->id }}" @selected(old('warehouse_id', $point->warehouse_id) == $w->id)>{{ $w->code }} · {{ $w->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label for="notes" class="form-label">Notes</label>
                    <textarea id="notes" name="notes" rows="2" class="form-control" maxlength="1000">{{ old('notes', $point->notes) }}</textarea>
                </div>
                <div class="col-12 form-check ms-1">
                    <input type="hidden" name="is_active" value="0">
                    <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $point->is_active))>
                    <label for="is_active" class="form-check-label">Active</label>
                </div>
            </div>
            <div class="mt-4"><button class="btn btn-rg">Save</button></div>
        </form>
    </div>
</x-app-layout>
