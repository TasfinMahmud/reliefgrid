{{-- Feature 12 – navigation entry (included from layouts/navigation.blade.php); Feature 13 adds damage grading --}}
<li class="nav-item dropdown">
    <a class="nav-link dropdown-toggle {{ request()->routeIs('repairs.*', 'damage.*') ? 'active' : '' }}" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Shelter</a>
    <ul class="dropdown-menu">
        <li><a class="dropdown-item" href="{{ route('repairs.index') }}">Repair requests</a></li>
        @if(\Illuminate\Support\Facades\Route::has('damage.index'))
            <li><a class="dropdown-item" href="{{ route('damage.index') }}">Damage assessments</a></li>
            @can('create', \App\Models\DamageAssessment::class)
                <li><a class="dropdown-item" href="{{ route('damage.create') }}">Grade a damaged shelter</a></li>
            @endcan
        @endif
    </ul>
</li>
