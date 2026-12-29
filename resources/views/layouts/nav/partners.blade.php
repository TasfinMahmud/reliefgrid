{{-- Feature 8 – sidebar entry (included from layouts/navigation.blade.php); Feature 9 adds the referral items --}}
<x-side.menu icon="partners" label="Partners &amp; referrals" :active="request()->routeIs('partners.*', 'referrals.*')">
    <x-side.link :href="route('partners.services.index')" :active="request()->routeIs('partners.services.index', 'partners.services.show', 'partners.services.create', 'partners.services.edit')">Service directory</x-side.link>
    <x-side.link :href="route('partners.services.map')">Coverage map &amp; gaps</x-side.link>
    <x-side.link :href="route('partners.index')" :active="request()->routeIs('partners.index', 'partners.show', 'partners.create', 'partners.edit')">Partner organisations</x-side.link>
    @if(\Illuminate\Support\Facades\Route::has('referrals.index'))
        <x-side.divider />
        <x-side.link :href="route('referrals.index')" :active="request()->routeIs('referrals.index', 'referrals.show')">Referrals</x-side.link>
        @can('create', \App\Models\Referral::class)
            <x-side.link :href="route('referrals.create')">Refer someone</x-side.link>
        @endcan
    @endif
</x-side.menu>
