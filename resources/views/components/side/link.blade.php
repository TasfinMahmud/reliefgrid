{{-- A sidebar link. With an icon it is a top-level entry; without, a sub-menu entry.
     Highlighted when :active is true, or by default when the current URL is the link's URL. --}}
@props(['href', 'icon' => null, 'active' => null])
@php($isActive = $active ?? (rtrim(request()->url(), '/') === rtrim(strtok($href, '?'), '/')))
<li class="rg-nav-item">
    <a href="{{ $href }}" class="{{ $icon ? 'rg-nav-link' : 'rg-subnav-link' }} {{ $isActive ? 'active' : '' }}" @if($isActive) aria-current="page" @endif>
        @if($icon)<x-icon :name="$icon" />@endif
        <span>{{ $slot }}</span>
    </a>
</li>
