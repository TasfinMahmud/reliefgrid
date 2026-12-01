{{-- Feature 16 – navigation entry (included from layouts/navigation.blade.php) --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('cash.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Vouchers</a>
    <ul class="dropdown-menu">
        @can('redeem', \App\Models\Voucher::class)
            <li><a class="dropdown-item" href="{{ route('cash.redeem') }}">Redeem a voucher</a></li>
        @endcan
        <li><a class="dropdown-item" href="{{ route('cash.programmes.index') }}">Voucher programmes</a></li>
        <li><a class="dropdown-item" href="{{ route('cash.claims.index') }}">Vendor claims</a></li>
        <li><a class="dropdown-item" href="{{ route('cash.vendors.index') }}">Vendors</a></li>
    </ul>
</li>
