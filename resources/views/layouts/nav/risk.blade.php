{{-- Feature 15 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('risk.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Risk</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('risk.index') }}">Block risk scores</a></li>
        <li><a class="dropdown-item" href="{{ route('risk.priorities') }}">Pre-positioning &amp; repair priorities</a></li>
        @can('record', \App\Models\BlockRiskScore::class)
            <li><a class="dropdown-item" href="{{ route('risk.rainfall') }}">Record rainfall</a></li>
        @endcan
    </ul>
</li>
