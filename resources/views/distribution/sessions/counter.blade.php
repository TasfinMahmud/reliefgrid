<x-app-layout :title="'Counter '.$session->code">
    <x-slot name="header">
        <div>
            <h1>Counter · {{ $session->code }} <x-badge :status="$session->status" class="align-middle fs-6" /></h1>
            <div class="text-muted small">{{ $session->point->display_name }} · {{ $session->cycle->name }} · stock from {{ $session->warehouse->code }}</div>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <span id="net-status" class="badge bg-secondary">Checking…</span>
            <span id="queue-status" class="badge bg-light text-dark border">0 waiting to sync</span>
            <button type="button" id="btn-sync" class="btn btn-outline-secondary btn-sm">Sync now</button>
            <button type="button" id="btn-manifest" class="btn btn-outline-secondary btn-sm">Download offline list</button>
            <a href="{{ route('distribution.sessions.show', $session) }}" class="btn btn-outline-secondary btn-sm">Session summary</a>
        </div>
    </x-slot>

    <div id="counter-alert" class="alert d-none" role="status"></div>
    @unless($session->isOpen())
        <div class="alert alert-secondary">This session is closed. No new handovers can be recorded, but writes queued offline before it closed can still be synced.</div>
    @endunless

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">1 · Scan the household card</div>
                <div class="card-body">
                    <form id="scan-form" autocomplete="off">
                        <label for="token-input" class="form-label">Token UID</label>
                        <div class="input-group">
                            <input id="token-input" class="form-control form-control-lg font-monospace" placeholder="Scan or type the code on the card" maxlength="60" @disabled(! $session->isOpen()) autofocus>
                            <button class="btn btn-rg" @disabled(! $session->isOpen())>Check</button>
                        </div>
                        <div class="form-text">A USB/Bluetooth QR scanner types the code and presses Enter automatically.</div>
                    </form>
                    <button type="button" id="btn-camera" class="btn btn-outline-secondary btn-sm mt-3 d-none">Scan with camera</button>
                    <video id="camera" class="w-100 mt-2 rounded d-none" playsinline muted></video>
                </div>
            </div>

            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">Offline readiness</div>
                <div class="card-body small">
                    <div id="manifest-info" class="mb-2 text-muted">No offline list on this device yet.</div>
                    <p class="mb-0 text-muted">
                        Download the offline list while you still have a connection. If the network drops, cards are verified against that list,
                        handovers are queued on this device and uploaded automatically when the connection returns. Every handover carries its own ID,
                        so uploading the same write twice never issues twice.
                    </p>
                </div>
            </div>

            @if($session->isOpen())
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#exceptionModal">Record an exception</button>
            @endif
        </div>

        <div class="col-lg-7">
            <div class="card shadow-sm mb-4">
                <div class="card-header fw-semibold">2 · Verify and hand over</div>
                <div class="card-body" id="result">
                    <p class="text-muted mb-0">Scan a card to see the household's remaining entitlement.</p>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header fw-semibold d-flex justify-content-between">
                    <span>This device – recent activity</span>
                </div>
                <ul class="list-group list-group-flush small" id="activity">
                    <li class="list-group-item text-muted">Nothing yet.</li>
                </ul>
            </div>
        </div>
    </div>

    {{-- Exception form (submitted by JavaScript so it also works offline) --}}
    <div class="modal fade" id="exceptionModal" tabindex="-1" aria-labelledby="exceptionModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form id="exception-form" class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exceptionModalLabel">Record an exception</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="exception-type" class="form-label required">Type</label>
                        <select id="exception-type" class="form-select" required>
                            @foreach($manualTypes as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="exception-token" class="form-label">Card / token UID (if any)</label>
                        <input id="exception-token" class="form-control font-monospace" maxlength="60">
                    </div>
                    <label for="exception-details" class="form-label required">What happened</label>
                    <textarea id="exception-details" rows="3" class="form-control" required minlength="5" maxlength="1000"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-rg">Record</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        window.RG_COUNTER = {{ Js::from($config) }};
    </script>
    <script src="{{ asset('js/distribution-counter.js') }}" defer></script>
</x-app-layout>
