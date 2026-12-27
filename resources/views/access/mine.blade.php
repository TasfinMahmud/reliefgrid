<x-app-layout title="My data access">
    <x-slot name="header">
        <div>
            <h1>My data access</h1>
            <div class="text-muted small">Every personal record you opened in the last 30 days is logged here, as it is for every user. Managers review unusual patterns; you can see exactly what is recorded about you.</div>
        </div>
    </x-slot>

    @if($flags->isNotEmpty())
        <div class="card shadow-sm mb-3">
            <div class="card-header fw-semibold">Reviews of your access</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light"><tr><th>Flag</th><th>Rule</th><th>Window</th><th class="text-end">Records</th><th>Outcome</th></tr></thead>
                    <tbody>
                    @foreach($flags as $f)
                        <tr>
                            <td>{{ $f->code }}</td>
                            <td>{{ $f->ruleLabel() }}<div class="small text-muted">{{ $f->ruleDescription() }}</div></td>
                            <td class="small text-nowrap">{{ $f->window_start->format('d M Y H:i') }} – {{ $f->window_end->format('H:i') }}</td>
                            <td class="text-end">{{ $f->records }}</td>
                            <td><x-badge :status="$f->status" />@if($f->review_note)<div class="small text-muted">{{ $f->review_note }}</div>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead class="table-light"><tr><th>When</th><th>Action</th><th>Record</th></tr></thead>
                <tbody>
                @forelse($logs as $l)
                    <tr>
                        <td class="small text-nowrap">{{ $l->accessed_at->format('d M Y H:i:s') }}</td>
                        <td>{{ $l->action }}@if($l->sensitive) <span class="badge bg-danger-subtle text-danger border border-danger-subtle">sensitive</span>@endif</td>
                        <td>@if($l->subjectUrl())<a href="{{ $l->subjectUrl() }}">{{ $l->subject() }}</a>@else{{ $l->subject() }}@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-muted">You have not opened a personal record in the last 30 days.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())<div class="card-footer">{{ $logs->links() }}</div>@endif
    </div>

    <div class="card shadow-sm">
        <div class="card-header fw-semibold">What is logged</div>
        <div class="card-body small">
            <p>Opening any of these pages writes one row with your name, the record's code (never the person's name), the time and your IP address:</p>
            <ul class="mb-0">
                @foreach($routes as $route => $r)
                    <li>{{ $r['label'] }}@if($r['sensitive'] ?? false) <span class="text-danger">(sensitive)</span>@endif</li>
                @endforeach
            </ul>
        </div>
    </div>
</x-app-layout>
