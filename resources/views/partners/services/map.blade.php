<x-app-layout title="Service coverage map">
    <x-slot name="header">
        <div>
            <h1>Service coverage by block</h1>
            <div class="text-muted small">Number of active services of each category that cover a block. Core categories (health, nutrition, protection, WASH, psychosocial) missing from a block are gaps.</div>
        </div>
        <a href="{{ route('partners.services.index') }}" class="btn btn-outline-secondary btn-sm">Directory</a>
    </x-slot>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0 text-center">
                <thead class="table-light">
                    <tr><th class="text-start">Block</th>@foreach($categories as $c)<th class="small">{{ $c->label() }}{!! $c->isCore() ? ' <span class="text-danger" title="core service">*</span>' : '' !!}</th>@endforeach<th>Gaps</th></tr>
                </thead>
                <tbody>
                @foreach($rows as $row)
                    <tr>
                        <td class="text-start"><a href="{{ route('partners.services.index', ['block' => $row['block']->id]) }}" class="fw-semibold">{{ $row['block']->code }}</a> <span class="small text-muted">{{ $row['block']->name }}</span></td>
                        @foreach($categories as $c)
                            @php($n = $row['services'][$c->value])
                            <td class="{{ $n > 0 ? 'table-success' : ($c->isCore() ? 'table-danger' : '') }}">
                                @if($n > 0)<a href="{{ route('partners.services.index', ['block' => $row['block']->id, 'category' => $c->value]) }}" class="text-dark text-decoration-none">{{ $n }}</a>@else<span class="text-muted">–</span>@endif
                            </td>
                        @endforeach
                        <td>@if($row['gaps'] === [])<span class="badge bg-success">none</span>@else<span class="badge bg-danger">{{ count($row['gaps']) }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer small text-muted">* core category. A cell counts services whose coverage includes the block and that are active today (status, validity dates and partner all active).</div>
    </div>
</x-app-layout>
