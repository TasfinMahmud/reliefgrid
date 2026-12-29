{{-- Feature 20 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.link icon="reports" :href="route('reports.index')" :active="request()->routeIs('reports.*')">Reports &amp; donors</x-side.link>
