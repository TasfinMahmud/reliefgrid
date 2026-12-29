{{-- Feature 17 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="fuel" label="Clean fuel" :active="request()->routeIs('fuel.*')">
    <x-side.link :href="route('fuel.index')" :active="request()->routeIs('fuel.index', 'fuel.show')">LPG enrolments</x-side.link>
    <x-side.link :href="route('fuel.monitoring')">Overdue &amp; early refills</x-side.link>
    @can('create', \App\Models\FuelEnrolment::class)
        <x-side.link :href="route('fuel.create')">Enrol a household</x-side.link>
    @endcan
</x-side.menu>
