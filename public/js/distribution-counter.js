/*
 * ReliefGrid – Feature 3: distribution counter that keeps working offline.
 *
 * Online : every scan is verified by the server and every handover is recorded immediately.
 * Offline: cards are verified against the "offline list" (manifest) stored in IndexedDB,
 *          handovers are queued in IndexedDB and uploaded to /sync when the connection returns.
 * Every handover carries a UUID created on this device. The server records each UUID once,
 * so uploading the same write twice (or from two devices) can never issue twice.
 */
(() => {
    'use strict';

    const cfg = window.RG_COUNTER;
    if (!cfg) {
        return;
    }

    const CACHE = 'rg-distribution-v1';
    const $ = (selector) => document.querySelector(selector);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    const num = (value) => {
        const n = Math.round(Number(value || 0) * 100) / 100;
        return Number.isInteger(n) ? String(n) : n.toFixed(2).replace(/0$/, '');
    };
    const uuid = () => (window.crypto && crypto.randomUUID)
        ? crypto.randomUUID()
        : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
            const r = (Math.random() * 16) | 0;
            return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
        });
    const normaliseUid = (value) => String(value || '').trim().toUpperCase();

    let db = null;
    let manifest = null;
    let online = navigator.onLine;
    let syncing = false;
    let current = null; // the household currently shown in the result panel

    // ------------------------------------------------------------------
    // IndexedDB (manifests, queued writes, activity log)
    // ------------------------------------------------------------------
    function openDb() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open('reliefgrid-distribution', 1);
            request.onupgradeneeded = () => {
                const d = request.result;
                d.createObjectStore('manifests', { keyPath: 'session_id' });
                d.createObjectStore('queue', { keyPath: 'client_uuid' }).createIndex('session_id', 'session_id');
                d.createObjectStore('activity', { keyPath: 'client_uuid' }).createIndex('session_id', 'session_id');
            };
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    function idbGet(store, key) {
        return new Promise((resolve, reject) => {
            const request = db.transaction(store).objectStore(store).get(key);
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
    }

    function idbPut(store, value) {
        return new Promise((resolve, reject) => {
            const tx = db.transaction(store, 'readwrite');
            tx.objectStore(store).put(value);
            tx.oncomplete = () => resolve();
            tx.onerror = () => reject(tx.error);
        });
    }

    function idbDelete(store, key) {
        return new Promise((resolve, reject) => {
            const tx = db.transaction(store, 'readwrite');
            tx.objectStore(store).delete(key);
            tx.oncomplete = () => resolve();
            tx.onerror = () => reject(tx.error);
        });
    }

    function idbForSession(store) {
        return new Promise((resolve, reject) => {
            const request = db.transaction(store).objectStore(store).index('session_id').getAll(cfg.sessionId);
            request.onsuccess = () => resolve(request.result || []);
            request.onerror = () => reject(request.error);
        });
    }

    // ------------------------------------------------------------------
    // Network helpers
    // ------------------------------------------------------------------
    class NetworkError extends Error {}

    async function request(url, options = {}) {
        let response;
        try {
            response = await fetch(url, {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                ...options,
            });
        } catch (e) {
            setOnline(false);
            throw new NetworkError('offline');
        }
        setOnline(true);
        let body = null;
        try {
            body = await response.json();
        } catch (e) {
            body = null;
        }
        return { status: response.status, ok: response.ok, body };
    }

    function problem(res) {
        if (res.status === 419 || res.status === 401) {
            return 'Your login has expired. Reload this page while online and log in again – queued writes are kept on this device.';
        }
        if (res.status === 403) {
            return 'You are not allowed to do this, or the session has been closed.';
        }
        if (res.body?.message) {
            return res.body.message;
        }
        return 'The server could not process the request (HTTP ' + res.status + ').';
    }

    // ------------------------------------------------------------------
    // UI helpers
    // ------------------------------------------------------------------
    function setOnline(value) {
        online = value;
        const badge = $('#net-status');
        badge.textContent = value ? 'Online' : 'Offline – writes are queued on this device';
        badge.className = 'badge ' + (value ? 'bg-success' : 'bg-warning text-dark');
    }

    function flash(message, kind = 'info') {
        const box = $('#counter-alert');
        box.className = 'alert alert-' + kind;
        box.textContent = message;
    }

    async function refreshQueueBadge() {
        const queued = await idbForSession('queue');
        const badge = $('#queue-status');
        badge.textContent = queued.length + ' waiting to sync';
        badge.className = 'badge ' + (queued.length ? 'bg-warning text-dark' : 'bg-light text-dark border');
        return queued.length;
    }

    function renderManifestInfo() {
        const info = $('#manifest-info');
        if (!manifest) {
            info.innerHTML = '<span class="text-danger">No offline list on this device yet.</span> Download it before the network drops.';
            return;
        }
        const count = Object.keys(manifest.households || {}).length;
        const at = new Date(manifest.generated_at);
        info.innerHTML = '<span class="text-success fw-semibold">Offline list ready:</span> ' + count +
            ' households, downloaded ' + esc(at.toLocaleString()) + '.';
    }

    async function log(entry) {
        const existing = await idbGet('activity', entry.client_uuid);
        await idbPut('activity', { ...(existing || {}), ...entry, session_id: cfg.sessionId, at: existing?.at || new Date().toISOString() });
        await renderActivity();
    }

    async function renderActivity() {
        const rows = (await idbForSession('activity')).sort((a, b) => (a.at < b.at ? 1 : -1)).slice(0, 15);
        const list = $('#activity');
        if (!rows.length) {
            list.innerHTML = '<li class="list-group-item text-muted">Nothing yet.</li>';
            return;
        }
        const badge = {
            issued: 'bg-success', partial: 'bg-warning text-dark', queued: 'bg-info text-dark', duplicate: 'bg-secondary',
            rejected: 'bg-danger', recorded: 'bg-secondary',
        };
        list.innerHTML = rows.map((r) => '<li class="list-group-item d-flex justify-content-between gap-2">' +
            '<span><span class="badge ' + (badge[r.status] || 'bg-secondary') + ' me-1">' + esc(r.status) + '</span>' +
            '<strong>' + esc(r.household || '') + '</strong> ' + esc(r.message || '') + '</span>' +
            '<span class="text-muted text-nowrap">' + esc(new Date(r.at).toLocaleTimeString()) + '</span></li>').join('');
    }

    // ------------------------------------------------------------------
    // Offline list (manifest)
    // ------------------------------------------------------------------
    async function downloadManifest(silent = false) {
        try {
            const res = await request(cfg.urls.manifest, { method: 'GET', headers: { 'Accept': 'application/json' } });
            if (!res.ok) {
                if (!silent) flash(problem(res), 'danger');
                return;
            }
            manifest = res.body;
            await applyQueuedToManifest();
            await idbPut('manifests', { session_id: cfg.sessionId, ...manifest });
            renderManifestInfo();
            if (!silent) flash('Offline list downloaded.', 'success');
        } catch (e) {
            if (!silent) flash('No connection – using the offline list already on this device.', 'warning');
        }
    }

    /** Writes still waiting in the queue are not in a fresh server manifest yet: subtract them locally. */
    async function applyQueuedToManifest() {
        if (!manifest) return;
        for (const op of await idbForSession('queue')) {
            if (op.kind === 'issue') subtractFromManifest(op.token_uid, op.items);
        }
    }

    function subtractFromManifest(tokenUid, items) {
        const household = manifest?.households?.[tokenUid];
        if (!household) return;
        household.lines.forEach((line) => {
            const given = Number(items?.[line.item_id] ?? 0);
            line.remaining = Math.max(0, Math.round((line.remaining - given) * 100) / 100);
        });
    }

    async function saveManifest() {
        if (manifest) await idbPut('manifests', { session_id: cfg.sessionId, ...manifest });
    }

    // ------------------------------------------------------------------
    // Verify
    // ------------------------------------------------------------------
    async function onScan(event) {
        event.preventDefault();
        const uid = normaliseUid($('#token-input').value);
        if (!uid) return;
        $('#token-input').value = '';
        $('#result').innerHTML = '<p class="text-muted mb-0">Checking ' + esc(uid.slice(-6)) + '…</p>';

        if (online) {
            try {
                const res = await request(cfg.urls.verify, { method: 'POST', body: JSON.stringify({ token_uid: uid }) });
                if (res.ok) {
                    renderVerification(uid, res.body, false);
                } else {
                    renderError(uid, problem(res), null);
                }
                return;
            } catch (e) {
                // fall through to the offline check
            }
        }
        renderVerification(uid, verifyOffline(uid), true);
    }

    function verifyOffline(uid) {
        if (!manifest) {
            return { ok: false, message: 'You are offline and this device has no offline list. Record an exception or try again when online.', household: null, lines: [] };
        }
        const h = manifest.households[uid];
        if (!h) {
            return { ok: false, type_label: 'Unknown card', message: 'This card is not in the offline list (unknown, lost/replaced or not entitled). Check the household\'s current card or record an exception.', household: null, lines: [] };
        }
        const lines = h.lines.map((l) => ({
            ...l,
            item: manifest.items[l.item_id]?.name || ('Item ' + l.item_id),
            unit: manifest.items[l.item_id]?.unit || '',
            available: manifest.stock?.[l.item_id],
        }));
        const household = { id: h.household_id, code: h.code, head_name: h.head_name, size: h.size, block: h.block };
        if (lines.reduce((sum, l) => sum + Number(l.remaining), 0) <= 0) {
            return { ok: false, type_label: 'Already collected', message: 'According to the offline list this household has already collected its full entitlement.', household, lines };
        }
        return { ok: true, message: 'Verified against the offline list.', household, lines };
    }

    function householdHtml(h) {
        if (!h) return '';
        return '<div class="d-flex justify-content-between align-items-start mb-3"><div>' +
            '<div class="fs-5 fw-semibold">' + esc(h.code) + ' · ' + esc(h.head_name) + '</div>' +
            '<div class="text-muted small">Household of ' + esc(h.size) + ' · block ' + esc(h.block || '—') + '</div></div></div>';
    }

    function renderError(uid, message, household, typeLabel) {
        current = null;
        $('#result').innerHTML = householdHtml(household) +
            '<div class="alert alert-danger mb-2"><strong>' + esc(typeLabel || 'Not verified') + '.</strong> ' + esc(message) + '</div>' +
            '<button type="button" class="btn btn-outline-secondary btn-sm" data-uid="' + esc(uid) + '" id="btn-exception-from-result">Record an exception for this card</button>';
        $('#btn-exception-from-result').addEventListener('click', () => {
            $('#exception-token').value = uid;
            window.bootstrap?.Modal.getOrCreateInstance($('#exceptionModal')).show();
        });
    }

    function renderVerification(uid, result, offline) {
        if (!result.ok) {
            renderError(uid, result.message, result.household, result.type_label);
            return;
        }
        current = { uid, household: result.household, lines: result.lines };
        const rows = result.lines.map((l) => '<tr>' +
            '<td>' + esc(l.item) + '</td>' +
            '<td class="text-end">' + num(l.entitled) + ' ' + esc(l.unit) + '</td>' +
            '<td class="text-end">' + num(l.remaining) + ' ' + esc(l.unit) + '</td>' +
            '<td class="text-end small text-muted">' + (l.available === undefined || l.available === null ? '—' : num(l.available)) + '</td>' +
            '<td style="width: 9rem"><input type="number" class="form-control form-control-sm text-end" data-item="' + esc(l.item_id) + '" ' +
            'min="0" max="' + esc(l.remaining) + '" step="0.01" value="' + esc(l.remaining) + '" ' + (l.remaining <= 0 ? 'disabled' : '') + '></td>' +
            '</tr>').join('');
        $('#result').innerHTML = householdHtml(result.household) +
            '<div class="alert alert-' + (offline ? 'warning' : 'success') + ' py-2 small">' + esc(result.message) +
            (offline ? ' The handover will be queued and uploaded later.' : '') + '</div>' +
            '<form id="handover-form"><div class="table-responsive"><table class="table table-sm align-middle">' +
            '<thead class="table-light"><tr><th>Item</th><th class="text-end">Entitled</th><th class="text-end">Remaining</th><th class="text-end">In stock</th><th>Hand over</th></tr></thead>' +
            '<tbody>' + rows + '</tbody></table></div>' +
            '<div class="row g-2 align-items-end"><div class="col-md-7"><label class="form-label small mb-1" for="proxy-name">Collected by someone else? Name of the proxy</label>' +
            '<input id="proxy-name" class="form-control form-control-sm" maxlength="120" placeholder="Leave empty if the household head collects"></div>' +
            '<div class="col-md-5 text-end"><button class="btn btn-rg">Confirm handover</button></div></div></form>';
        $('#handover-form').addEventListener('submit', onHandover);
    }

    // ------------------------------------------------------------------
    // Handover
    // ------------------------------------------------------------------
    async function onHandover(event) {
        event.preventDefault();
        if (!current) return;
        const items = {};
        let total = 0;
        document.querySelectorAll('#handover-form input[data-item]').forEach((input) => {
            const value = Math.min(Number(input.value || 0), Number(input.max || 0));
            if (value > 0) {
                items[input.dataset.item] = value;
                total += value;
            }
        });
        if (total <= 0) {
            flash('Enter at least one quantity to hand over.', 'warning');
            return;
        }
        const op = {
            kind: 'issue',
            client_uuid: uuid(),
            token_uid: current.uid,
            items,
            proxy_name: $('#proxy-name').value.trim() || null,
            issued_at: new Date().toISOString(),
        };
        const household = current.household?.code || '';
        current = null;
        event.submitter && (event.submitter.disabled = true);

        if (online) {
            try {
                const res = await request(cfg.urls.issue, { method: 'POST', body: JSON.stringify(op) });
                if (res.status === 200 || res.status === 422) {
                    const out = res.body || {};
                    if (out.status) {
                        subtractFromManifest(op.token_uid, Object.fromEntries((out.lines || []).map((l) => [l.item_id, l.quantity])));
                        await saveManifest();
                        await log({ client_uuid: op.client_uuid, household: out.household || household, status: out.status, message: out.message });
                        renderOutcome(out);
                        return;
                    }
                }
                flash(problem(res), 'danger');
                $('#result').innerHTML = '<p class="text-danger mb-0">' + esc(problem(res)) + '</p>';
                return;
            } catch (e) {
                // connection dropped while submitting: queue it (the UUID makes a retry safe)
            }
        }
        await enqueue(op, household);
    }

    async function enqueue(op, household) {
        await idbPut('queue', { ...op, session_id: cfg.sessionId, household });
        if (op.kind === 'issue') {
            subtractFromManifest(op.token_uid, op.items);
            await saveManifest();
        }
        await log({ client_uuid: op.client_uuid, household, status: 'queued', message: op.kind === 'issue' ? 'handover saved on this device' : 'exception saved on this device' });
        await refreshQueueBadge();
        $('#result').innerHTML = '<div class="alert alert-info mb-0"><strong>Saved on this device.</strong> It will be uploaded automatically when the connection returns.</div>';
        $('#token-input').focus();
    }

    function renderOutcome(out) {
        const kind = out.status === 'issued' ? 'success' : (out.status === 'partial' ? 'warning' : 'danger');
        const lines = (out.lines || []).map((l) => '<li>' + esc(l.item) + ': ' + num(l.quantity) + ' ' + esc(l.unit) + '</li>').join('');
        $('#result').innerHTML = '<div class="alert alert-' + kind + ' mb-0"><strong>' + esc(out.message) + '</strong>' +
            (lines ? '<ul class="mb-0 mt-2">' + lines + '</ul>' : '') + '</div>';
        $('#token-input').focus();
    }

    // ------------------------------------------------------------------
    // Exceptions
    // ------------------------------------------------------------------
    async function onException(event) {
        event.preventDefault();
        const op = {
            kind: 'exception',
            client_uuid: uuid(),
            type: $('#exception-type').value,
            token_uid: normaliseUid($('#exception-token').value) || null,
            details: $('#exception-details').value.trim(),
            occurred_at: new Date().toISOString(),
        };
        if (op.details.length < 5) {
            flash('Describe what happened (at least 5 characters).', 'warning');
            return;
        }
        window.bootstrap?.Modal.getOrCreateInstance($('#exceptionModal')).hide();
        $('#exception-form').reset();

        if (online) {
            try {
                const res = await request(cfg.urls.exception, { method: 'POST', body: JSON.stringify(op) });
                if (res.ok) {
                    await log({ client_uuid: op.client_uuid, household: op.token_uid ? '…' + op.token_uid.slice(-6) : '', status: 'recorded', message: res.body.message });
                    flash(res.body.message, 'success');
                } else {
                    flash(problem(res), 'danger');
                }
                return;
            } catch (e) {
                // queue below
            }
        }
        await enqueue(op, op.token_uid ? '…' + op.token_uid.slice(-6) : '');
    }

    // ------------------------------------------------------------------
    // Sync (replay the queue)
    // ------------------------------------------------------------------
    async function sync(manual = false) {
        if (syncing) return;
        const queued = await idbForSession('queue');
        if (!queued.length) {
            if (manual) flash('Nothing waiting to sync.', 'info');
            return;
        }
        syncing = true;
        try {
            const operations = queued.map(({ session_id, household, ...op }) => op);
            const res = await request(cfg.urls.sync, { method: 'POST', body: JSON.stringify({ operations }) });
            if (!res.ok) {
                flash(problem(res), 'danger');
                return;
            }
            let issued = 0;
            let problems = 0;
            for (const result of res.body.results || []) {
                const op = queued.find((q) => q.client_uuid === result.client_uuid);
                await idbDelete('queue', result.client_uuid);
                await log({ client_uuid: result.client_uuid, household: result.household || op?.household || '', status: result.status, message: result.message + ' (synced)' });
                if (['issued', 'partial', 'recorded', 'duplicate'].includes(result.status)) issued++;
                if (['partial', 'rejected'].includes(result.status)) problems++;
            }
            await refreshQueueBadge();
            await downloadManifest(true); // authoritative remaining quantities
            flash('Synced ' + (res.body.results || []).length + ' queued write(s)' + (problems ? ' – ' + problems + ' with exceptions, see recent activity.' : '.'), problems ? 'warning' : 'success');
        } catch (e) {
            if (manual) flash('Still offline – the queue stays on this device.', 'warning');
        } finally {
            syncing = false;
        }
    }

    // ------------------------------------------------------------------
    // Camera scanning (browsers with the BarcodeDetector API)
    // ------------------------------------------------------------------
    function setupCamera() {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia || !cfg.open) return;
        const button = $('#btn-camera');
        const video = $('#camera');
        button.classList.remove('d-none');
        let stream = null;
        button.addEventListener('click', async () => {
            if (stream) {
                stream.getTracks().forEach((t) => t.stop());
                stream = null;
                video.classList.add('d-none');
                button.textContent = 'Scan with camera';
                return;
            }
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            } catch (e) {
                flash('The camera could not be opened: ' + e.message, 'warning');
                return;
            }
            video.srcObject = stream;
            video.classList.remove('d-none');
            await video.play();
            button.textContent = 'Stop camera';
            const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
            const loop = async () => {
                if (!stream) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length) {
                        $('#token-input').value = codes[0].rawValue;
                        button.click();
                        $('#scan-form').requestSubmit();
                        return;
                    }
                } catch (e) { /* keep trying */ }
                setTimeout(loop, 300);
            };
            loop();
        });
    }

    // ------------------------------------------------------------------
    // Service worker: lets the counter page itself open without a connection
    // ------------------------------------------------------------------
    async function setupServiceWorker() {
        if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
        try {
            await navigator.serviceWorker.register(cfg.urls.serviceWorker, { scope: cfg.urls.scope });
            if ('caches' in window) {
                const assets = [location.href];
                document.querySelectorAll('script[src], link[rel="stylesheet"][href], link[rel="modulepreload"][href]').forEach((el) => {
                    const url = new URL(el.src || el.href, location.href);
                    if (url.origin === location.origin) assets.push(url.href);
                });
                const cache = await caches.open(CACHE);
                await Promise.all(assets.map((url) => cache.add(url).catch(() => null)));
            }
        } catch (e) {
            // offline support is an enhancement; the counter still works online without it
        }
    }

    // ------------------------------------------------------------------
    // Boot
    // ------------------------------------------------------------------
    async function boot() {
        setOnline(navigator.onLine);
        try {
            db = await openDb();
        } catch (e) {
            flash('This browser does not allow offline storage (private window?). The counter works online only.', 'warning');
            return;
        }
        const stored = await idbGet('manifests', cfg.sessionId);
        if (stored) {
            const { session_id, ...rest } = stored;
            manifest = rest;
        }
        renderManifestInfo();
        await renderActivity();
        await refreshQueueBadge();

        $('#scan-form').addEventListener('submit', onScan);
        $('#exception-form').addEventListener('submit', onException);
        $('#btn-manifest').addEventListener('click', () => downloadManifest(false));
        $('#btn-sync').addEventListener('click', () => sync(true));
        window.addEventListener('online', async () => {
            setOnline(true);
            await sync();
            downloadManifest(true);
        });
        window.addEventListener('offline', () => setOnline(false));
        setInterval(async () => {
            if ((await refreshQueueBadge()) > 0) sync();
        }, 30000);
        // Keep the offline list fresh while online, so a sudden network drop finds current quantities.
        setInterval(() => {
            if (online) downloadManifest(true);
        }, 5 * 60 * 1000);

        setupCamera();
        setupServiceWorker();

        if (navigator.onLine) {
            await sync();                  // upload anything left from last time first
            await downloadManifest(true);  // then refresh the offline list (other counters may have issued)
        }
    }

    boot();
})();
