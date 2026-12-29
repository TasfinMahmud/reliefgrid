{{-- Feature 3 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="distribution" label="Distribution" :active="request()->routeIs('distribution.*')">
    <x-side.link :href="route('distribution.sessions.index')" :active="request()->routeIs('distribution.sessions.*', 'distribution.counter*')">Sessions &amp; counter</x-side.link>
    <x-side.link :href="route('distribution.points.index')" :active="request()->routeIs('distribution.points.*')">Distribution points</x-side.link>
</x-side.menu>
