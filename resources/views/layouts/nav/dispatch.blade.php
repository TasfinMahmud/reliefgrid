{{-- Feature 7 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="dispatch" label="Dispatch" :active="request()->routeIs('dispatches.*', 'vehicles.*')">
    <x-side.link :href="route('dispatches.index')" :active="request()->routeIs('dispatches.*') && ! request()->routeIs('dispatches.discrepancies')">Dispatches</x-side.link>
    <x-side.link :href="route('dispatches.discrepancies')">Delivery discrepancies</x-side.link>
    <x-side.link :href="route('vehicles.index')" :active="request()->routeIs('vehicles.*')">Vehicles</x-side.link>
</x-side.menu>
