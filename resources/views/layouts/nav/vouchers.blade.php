{{-- Feature 16 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.menu icon="vouchers" label="Vouchers" :active="request()->routeIs('cash.*')">
    @can('redeem', \App\Models\Voucher::class)
        <x-side.link :href="route('cash.redeem')">Redeem a voucher</x-side.link>
    @endcan
    <x-side.link :href="route('cash.programmes.index')" :active="request()->routeIs('cash.programmes.*', 'cash.vouchers.*')">Voucher programmes</x-side.link>
    <x-side.link :href="route('cash.claims.index')" :active="request()->routeIs('cash.claims.*')">Vendor claims</x-side.link>
    <x-side.link :href="route('cash.vendors.index')" :active="request()->routeIs('cash.vendors.*')">Vendors</x-side.link>
</x-side.menu>
