{{-- Feature 11 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item">
    <a class="nav-link {{ request()->routeIs('grievances.*') ? 'active' : '' }}" href="{{ route('grievances.index') }}">Grievances</a>
</li>
