{{-- Feature 3 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('distribution.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Distribution</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('distribution.sessions.index') }}">Sessions &amp; counter</a></li>
        <li><a class="dropdown-item" href="{{ route('distribution.points.index') }}">Distribution points</a></li>
    </ul>
</li>
