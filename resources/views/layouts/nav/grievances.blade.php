{{-- Feature 11 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.link icon="grievances" :href="route('grievances.index')" :active="request()->routeIs('grievances.*')">Grievances</x-side.link>
