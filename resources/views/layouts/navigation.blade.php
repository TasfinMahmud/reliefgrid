@php($user = auth()->user())
<nav class="navbar navbar-expand-lg navbar-rg navbar-dark shadow-sm no-print" style="--bs-navbar-nav-link-padding-x: .4rem">
    <div class="container-xxl">
        <a class="navbar-brand fw-bold {{ request()->routeIs('dashboard') ? 'text-warning' : '' }}" href="{{ route('dashboard') }}" title="Dashboard">ReliefGrid</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            {{-- the menu wraps onto a second line when there are more features than fit on one --}}
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 flex-wrap text-nowrap" style="font-size: .88rem">
                {{-- The brand links to the dashboard; with twenty features the menu needs the room. --}}
                <li class="nav-item d-lg-none">
                    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">Dashboard</a>
                </li>

                {{-- Feature navigation: each feature ships its own partial in resources/views/layouts/nav/.
                     Known partials are shown in menu order; any other partial in that folder is appended automatically. --}}
                @php($navOrder = ['households', 'cycles', 'distribution', 'vouchers', 'warehouse', 'dispatch', 'fuel', 'shelter', 'reforestation', 'preparedness', 'risk', 'grievances', 'triage', 'partners', 'reports', 'access'])
                @foreach($navOrder as $navPartial)
                    @includeIf('layouts.nav.'.$navPartial)
                @endforeach
                @foreach(glob(resource_path('views/layouts/nav/*.blade.php')) ?: [] as $navFile)
                    @unless(in_array(basename($navFile, '.blade.php'), $navOrder, true))
                        @include('layouts.nav.'.basename($navFile, '.blade.php'))
                    @endunless
                @endforeach

                @if($user->isManager())
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle {{ request()->routeIs('blocks.*', 'items.*', 'admin.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Setup</a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('blocks.index') }}">Blocks</a></li>
                            <li><a class="dropdown-item" href="{{ route('items.index') }}">Item catalogue</a></li>
                            @if($user->isAdmin())
                                <li><a class="dropdown-item" href="{{ route('admin.users.index') }}">Users &amp; roles</a></li>
                            @endif
                        </ul>
                    </li>
                @endif
            </ul>

            @if(Route::has('tokens.lookup'))
                <form class="d-flex me-lg-2 mb-2 mb-lg-0" method="POST" action="{{ route('tokens.lookup') }}" role="search">
                    @csrf
                    <input class="form-control form-control-sm" style="width: 7.5rem" type="search" name="token_uid" placeholder="Token lookup" aria-label="Token UID" required>
                </form>
            @endif

            <ul class="navbar-nav text-nowrap">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        {{ $user->name }} <span class="badge bg-light text-dark ms-1">{{ $user->roleLabel() }}</span>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="{{ route('dashboard') }}">Dashboard</a></li>
                        <li><a class="dropdown-item" href="{{ route('profile.edit') }}">Profile</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item">Log out</button>
                            </form>
                        </li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
