{{-- Feature 7 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('dispatches.*', 'vehicles.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Dispatch</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('dispatches.index') }}">Dispatches</a></li>
        <li><a class="dropdown-item" href="{{ route('dispatches.discrepancies') }}">Delivery discrepancies</a></li>
        <li><a class="dropdown-item" href="{{ route('vehicles.index') }}">Vehicles</a></li>
    </ul>
</li>
