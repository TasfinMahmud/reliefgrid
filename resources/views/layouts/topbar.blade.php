{{-- Top bar: menu button on small screens, the QR token lookup and the user menu. --}}
@php($user = auth()->user())
<header class="rg-topbar no-print">
    <button class="btn rg-topbar-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#rgSidebar" aria-controls="rgSidebar" aria-label="Open menu">
        <x-icon name="menu" :size="22" />
    </button>
    <a href="{{ route('dashboard') }}" class="rg-topbar-brand d-lg-none">ReliefGrid</a>

    @if(Route::has('tokens.lookup'))
        <form class="rg-search d-none d-sm-flex" method="POST" action="{{ route('tokens.lookup') }}" role="search">
            @csrf
            <x-icon name="search" :size="14" class="rg-search-icon" />
            <input class="form-control form-control-sm" type="search" name="token_uid" placeholder="Look up a QR token…" aria-label="Token UID" required>
        </form>
    @endif

    <div class="dropdown ms-auto">
        <button class="btn rg-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="rg-avatar">{{ collect(explode(' ', $user->name))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('') }}</span>
            <span class="d-none d-md-inline text-start lh-sm">
                <span class="d-block fw-semibold">{{ $user->name }}</span>
                <span class="d-block small text-muted">{{ $user->roleLabel() }}</span>
            </span>
            <x-icon name="chevron" :size="12" class="text-muted" />
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li class="px-3 py-2 d-md-none"><div class="fw-semibold">{{ $user->name }}</div><div class="small text-muted">{{ $user->roleLabel() }}</div></li>
            <li class="d-md-none"><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('dashboard') }}"><x-icon name="dashboard" class="me-2" />Dashboard</a></li>
            <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><x-icon name="person" class="me-2" />Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item"><x-icon name="logout" class="me-2" />Log out</button>
                </form>
            </li>
        </ul>
    </div>
</header>
