{{-- Feature 1 – navigation entry (included from layouts/navigation.blade.php); Feature 4 adds the review items --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('households.*', 'tokens.*', 'review.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Households</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('households.index') }}">All households</a></li>
        @can('create', \App\Models\Household::class)
            <li><a class="dropdown-item" href="{{ route('households.create') }}">Register household</a></li>
        @endcan
        @if(\Illuminate\Support\Facades\Route::has('review.check'))
            @can('check', \App\Models\ReviewFlag::class)
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="{{ route('review.check') }}">Check before registering</a></li>
            @endcan
            @can('viewAny', \App\Models\ReviewFlag::class)
                <li><a class="dropdown-item" href="{{ route('review.index') }}">Duplicate &amp; anomaly review</a></li>
            @endcan
        @endif
    </ul>
</li>
