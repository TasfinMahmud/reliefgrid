{{-- Feature 17 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('fuel.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Clean fuel</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('fuel.index') }}">LPG enrolments</a></li>
        <li><a class="dropdown-item" href="{{ route('fuel.monitoring') }}">Overdue &amp; early refills</a></li>
        @can('create', \App\Models\FuelEnrolment::class)
            <li><a class="dropdown-item" href="{{ route('fuel.create') }}">Enrol a household</a></li>
        @endcan
    </ul>
</li>
