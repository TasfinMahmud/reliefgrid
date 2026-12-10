{{-- Feature 10 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item">
    <a class="nav-link {{ request()->routeIs('triage.*') ? 'active' : '' }}" href="{{ route('triage.index') }}">Triage</a>
</li>
