{{-- The left sidebar. Every feature ships its own entry in resources/views/layouts/nav/<feature>.blade.php
     (built from <x-side.menu> / <x-side.link>); this file only decides the sections they are shown in.
     A feature that is not listed below is shown under "More" automatically. --}}
@php
    $user = auth()->user();
    $navSections = [
        'Registration' => ['households', 'cycles'],
        'Assistance delivery' => ['distribution', 'vouchers', 'fuel'],
        'Supply chain' => ['warehouse', 'dispatch'],
        'Shelter & environment' => ['shelter', 'reforestation'],
        'Hazards' => ['preparedness', 'risk'],
        'People & protection' => ['grievances', 'triage', 'partners'],
        'Oversight' => ['reports', 'access'],
    ];
    $listed = array_merge(...array_values($navSections));
    $others = collect(glob(resource_path('views/layouts/nav/*.blade.php')) ?: [])
        ->map(fn ($f) => basename($f, '.blade.php'))
        ->reject(fn ($n) => in_array($n, $listed, true))
        ->values()->all();
    if ($others) {
        $navSections['More'] = $others;
    }
    $navSections = array_filter(array_map(fn ($partials) => array_values(array_filter($partials, fn ($p) => view()->exists('layouts.nav.'.$p))), $navSections));
@endphp
<aside class="rg-sidebar offcanvas-lg offcanvas-start no-print" tabindex="-1" id="rgSidebar" aria-label="Main menu">
    <div class="rg-sidebar-brand">
        <a href="{{ route('dashboard') }}" class="rg-brand" title="Dashboard">
            <span class="rg-brand-mark"><x-icon name="logo" :size="18" /></span>
            <span>
                <span class="rg-brand-name">ReliefGrid</span>
                <span class="rg-brand-sub">Aid &amp; settlement resilience</span>
            </span>
        </a>
        <button type="button" class="btn-close btn-close-white d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#rgSidebar" aria-label="Close menu"></button>
    </div>

    <nav class="rg-sidebar-nav">
        <ul class="rg-nav">
            <x-side.link icon="dashboard" :href="route('dashboard')" :active="request()->routeIs('dashboard')">Dashboard</x-side.link>
        </ul>

        @foreach($navSections as $section => $partials)
            <div class="rg-nav-section">{{ $section }}</div>
            <ul class="rg-nav">
                @foreach($partials as $navPartial)
                    @include('layouts.nav.'.$navPartial)
                @endforeach
            </ul>
        @endforeach

        @if($user->isManager())
            <div class="rg-nav-section">Setup</div>
            <ul class="rg-nav">
                <x-side.menu icon="setup" label="Setup" :active="request()->routeIs('blocks.*', 'items.*', 'admin.*')">
                    <x-side.link :href="route('blocks.index')" :active="request()->routeIs('blocks.*')">Blocks</x-side.link>
                    <x-side.link :href="route('items.index')" :active="request()->routeIs('items.*')">Item catalogue</x-side.link>
                    @if($user->isAdmin())
                        <x-side.link :href="route('admin.users.index')" :active="request()->routeIs('admin.*')">Users &amp; roles</x-side.link>
                    @endif
                </x-side.menu>
            </ul>
        @endif
    </nav>

    <div class="rg-sidebar-foot">CSE470 · Group 8 · Sprint 4</div>
</aside>
