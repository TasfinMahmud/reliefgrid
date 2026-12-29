{{-- Feature 1 – sidebar entry (included from layouts/navigation.blade.php); Feature 4 adds the review items --}}
<x-side.menu icon="households" label="Households" :active="request()->routeIs('households.*', 'tokens.*', 'review.*')">
    <x-side.link :href="route('households.index')" :active="request()->routeIs('households.index', 'households.show', 'households.edit', 'tokens.*')">All households</x-side.link>
    @can('create', \App\Models\Household::class)
        <x-side.link :href="route('households.create')">Register household</x-side.link>
    @endcan
    @if(\Illuminate\Support\Facades\Route::has('review.check'))
        <x-side.divider />
        @can('check', \App\Models\ReviewFlag::class)
            <x-side.link :href="route('review.check')">Check before registering</x-side.link>
        @endcan
        @can('viewAny', \App\Models\ReviewFlag::class)
            <x-side.link :href="route('review.index')" :active="request()->routeIs('review.index', 'review.show')">Duplicate &amp; anomaly review</x-side.link>
        @endcan
    @endif
</x-side.menu>
