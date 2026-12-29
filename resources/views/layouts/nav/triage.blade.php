{{-- Feature 10 – sidebar entry (included from layouts/navigation.blade.php) --}}
<x-side.link icon="triage" :href="route('triage.index')" :active="request()->routeIs('triage.*')">Complaint triage</x-side.link>
