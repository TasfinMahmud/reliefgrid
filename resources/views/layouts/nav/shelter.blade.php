{{-- Feature 12 – sidebar entry (included from layouts/navigation.blade.php); Feature 13 adds damage grading --}}
<x-side.menu icon="shelter" label="Shelter" :active="request()->routeIs('repairs.*', 'damage.*')">
    <x-side.link :href="route('repairs.index')" :active="request()->routeIs('repairs.*')">Repair requests</x-side.link>
    @if(\Illuminate\Support\Facades\Route::has('damage.index'))
        <x-side.link :href="route('damage.index')" :active="request()->routeIs('damage.index', 'damage.show')">Damage assessments</x-side.link>
        @can('create', \App\Models\DamageAssessment::class)
            <x-side.link :href="route('damage.create')">Grade a damaged shelter</x-side.link>
        @endcan
    @endif
</x-side.menu>
