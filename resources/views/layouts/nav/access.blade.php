{{-- Feature 19 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('access.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Privacy</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('access.mine') }}">My data access</a></li>
        @can('viewAny', \App\Models\DataAccessFlag::class)
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('access.index') }}">Access review</a></li>
            <li><a class="dropdown-item" href="{{ route('access.log') }}">Access log</a></li>
        @endcan
    </ul>
</li>
