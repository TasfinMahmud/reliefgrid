{{-- Feature 19 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="access" label="Privacy" :active="request()->routeIs('access.*')">
    <x-side.link :href="route('access.mine')">My data access</x-side.link>
    @can('viewAny', \App\Models\DataAccessFlag::class)
        <x-side.divider />
        <x-side.link :href="route('access.index')" :active="request()->routeIs('access.index', 'access.show')">Access review</x-side.link>
        <x-side.link :href="route('access.log')">Access log</x-side.link>
    @endcan
</x-side.menu>
