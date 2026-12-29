{{-- Feature 14 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="preparedness" label="Preparedness" :active="request()->routeIs('alerts.*', 'sites.*', 'incidents.*')">
    <x-side.link :href="route('alerts.index')" :active="request()->routeIs('alerts.*')">Hazard alerts</x-side.link>
    <x-side.link :href="route('sites.index')" :active="request()->routeIs('sites.*')">Evacuation sites</x-side.link>
    <x-side.link :href="route('incidents.index')" :active="request()->routeIs('incidents.*')">Incidents</x-side.link>
</x-side.menu>
