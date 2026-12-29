{{-- Feature 5 – sidebar entry (included from layouts/navigation.blade.php); Feature 6 adds the forecast item --}}
<x-side.menu icon="warehouse" label="Warehouse" :active="request()->routeIs('warehouses.*', 'stock.*', 'transfers.*', 'forecasts.*')">
    <x-side.link :href="route('warehouses.index')" :active="request()->routeIs('warehouses.*', 'stock.receive', 'stock.issue', 'stock.batch')">Warehouses &amp; stock</x-side.link>
    <x-side.link :href="route('transfers.index')" :active="request()->routeIs('transfers.*')">Transfers</x-side.link>
    <x-side.link :href="route('stock.ledger')">Movement ledger</x-side.link>
    <x-side.link :href="route('stock.expiry')">Expiry alerts</x-side.link>
    @if(\Illuminate\Support\Facades\Route::has('forecasts.index'))
        <x-side.divider />
        <x-side.link :href="route('forecasts.index')" :active="request()->routeIs('forecasts.*')">Demand forecasts</x-side.link>
    @endif
</x-side.menu>
