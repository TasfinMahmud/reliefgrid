{{-- Feature 2 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.link icon="cycles" :href="route('cycles.index')" :active="request()->routeIs('cycles.*')">Assistance cycles</x-side.link>
