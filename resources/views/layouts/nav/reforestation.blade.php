{{-- Feature 18 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('reforestation.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Reforestation</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('reforestation.index') }}">Plots &amp; survival</a></li>
        @can('create', \App\Models\ReforestationPlot::class)
            <li><a class="dropdown-item" href="{{ route('reforestation.create') }}">Register a plot</a></li>
        @endcan
    </ul>
</li>
