{{-- A feature in the sidebar with its own sub-menu. Opens automatically on the feature's pages.
     <x-side.menu icon="households" label="Households" :active="request()->routeIs('households.*')"> <x-side.link …/> </x-side.menu> --}}
@props(['icon', 'label', 'active' => false])
@php($menuId = 'side-'.\Illuminate\Support\Str::slug($label))
<li class="rg-nav-item">
    <button type="button" class="rg-nav-link {{ $active ? 'active' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#{{ $menuId }}" aria-expanded="{{ $active ? 'true' : 'false' }}" aria-controls="{{ $menuId }}">
        <x-icon :name="$icon" />
        <span class="flex-grow-1 text-start">{{ $label }}</span>
        <x-icon name="chevron" :size="12" class="rg-chevron" />
    </button>
    <ul class="collapse rg-subnav {{ $active ? 'show' : '' }}" id="{{ $menuId }}">
        {{ $slot }}
    </ul>
</li>
