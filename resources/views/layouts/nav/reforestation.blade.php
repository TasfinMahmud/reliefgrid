{{-- Feature 18 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="reforestation" label="Reforestation" :active="request()->routeIs('reforestation.*')">
    <x-side.link :href="route('reforestation.index')" :active="request()->routeIs('reforestation.index', 'reforestation.show', 'reforestation.edit')">Plots &amp; survival</x-side.link>
    @can('create', \App\Models\ReforestationPlot::class)
        <x-side.link :href="route('reforestation.create')">Register a plot</x-side.link>
    @endcan
</x-side.menu>
