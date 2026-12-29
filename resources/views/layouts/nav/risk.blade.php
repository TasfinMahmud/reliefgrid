{{-- Feature 15 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="risk" label="Risk scoring" :active="request()->routeIs('risk.*')">
    <x-side.link :href="route('risk.index')" :active="request()->routeIs('risk.index', 'risk.blocks.*')">Block risk scores</x-side.link>
    <x-side.link :href="route('risk.priorities')">Pre-positioning &amp; repairs</x-side.link>
    @can('record', \App\Models\BlockRiskScore::class)
        <x-side.link :href="route('risk.rainfall')">Record rainfall</x-side.link>
    @endcan
</x-side.menu>
