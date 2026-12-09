{{-- Feature 8 – navigation entry (included from layouts/navigation.blade.php); Feature 9 adds the referral items --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('partners.*', 'referrals.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Partners</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('partners.services.index') }}">Service directory</a></li>
        <li><a class="dropdown-item" href="{{ route('partners.services.map') }}">Coverage map &amp; gaps</a></li>
        <li><a class="dropdown-item" href="{{ route('partners.index') }}">Partner organisations</a></li>
        @if(\Illuminate\Support\Facades\Route::has('referrals.index'))
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('referrals.index') }}">Referrals</a></li>
            @can('create', \App\Models\Referral::class)
                <li><a class="dropdown-item" href="{{ route('referrals.create') }}">Refer someone</a></li>
            @endcan
        @endif
    </ul>
</li>
