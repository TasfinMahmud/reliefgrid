<x-guest-layout>
    <h1 class="h4 mb-3">Welcome to ReliefGrid</h1>
    <p class="text-muted">
        ReliefGrid helps humanitarian teams register households and catch duplicates, plan and deliver assistance
        (in kind, vouchers and clean fuel), run warehouses and deliveries, repair shelters, prepare for hazards,
        handle complaints and referrals, track reforestation, and report to coordinators and donors – while
        keeping a record of who opened which personal record.
    </p>
    <div class="d-grid gap-2">
        <a href="{{ route('login') }}" class="btn btn-rg">Log in</a>
        <a href="{{ route('register') }}" class="btn btn-outline-secondary">Create a staff account</a>
    </div>
</x-guest-layout>
