{{-- Feature 5 – navigation entry (included from layouts/navigation.blade.php); Feature 6 adds the forecast item --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('warehouses.*', 'stock.*', 'transfers.*', 'forecasts.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Warehouse</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('warehouses.index') }}">Warehouses &amp; stock</a></li>
        <li><a class="dropdown-item" href="{{ route('transfers.index') }}">Transfers</a></li>
        <li><a class="dropdown-item" href="{{ route('stock.ledger') }}">Movement ledger</a></li>
        <li><a class="dropdown-item" href="{{ route('stock.expiry') }}">Expiry alerts</a></li>
        @if(\Illuminate\Support\Facades\Route::has('forecasts.index'))
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="{{ route('forecasts.index') }}">Demand forecasts</a></li>
        @endif
    </ul>
</li>
