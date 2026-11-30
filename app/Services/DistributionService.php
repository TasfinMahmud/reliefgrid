<?php

namespace App\Services;

use App\Enums\DistributionExceptionType;
use App\Enums\DistributionSessionStatus;
use App\Models\AssistanceCycle;
use App\Models\DistributionException;
use App\Models\DistributionIssuance;
use App\Models\DistributionIssuanceLine;
use App\Models\DistributionPoint;
use App\Models\DistributionSession;
use App\Models\Entitlement;
use App\Models\Household;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockMovement;
use App\Models\Token;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Feature 3 – Distribution session and queue management.
 *
 * Business rules
 *  - A session belongs to one distribution point and one *active* assistance cycle,
 *    and issues stock from one warehouse through the Feature 5 movement ledger.
 *  - A household can never receive more than its entitlement for the cycle, across
 *    all sessions and all counter devices.
 *  - Every handover carries a client-generated UUID. Replaying the same write (for
 *    example after a counter device comes back online) returns the original result
 *    instead of issuing again.
 *  - Anything that does not go as planned is recorded as an exception.
 */
class DistributionService
{
    public function __construct(private readonly StockService $stock) {}

    // ------------------------------------------------------------------
    // Session lifecycle
    // ------------------------------------------------------------------

    /**
     * @param  array{distribution_point_id:int, assistance_cycle_id:int, warehouse_id:int, session_date:string}  $data
     */
    public function openSession(array $data, User $actor): DistributionSession
    {
        $point = DistributionPoint::findOrFail($data['distribution_point_id']);
        $cycle = AssistanceCycle::findOrFail($data['assistance_cycle_id']);
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);

        $errors = [];
        if (! $point->is_active) {
            $errors['distribution_point_id'] = 'This distribution point is not active.';
        }
        if (! $cycle->isActive()) {
            $errors['assistance_cycle_id'] = 'Only an active (approved) assistance cycle can be distributed.';
        }
        if (! $warehouse->is_active) {
            $errors['warehouse_id'] = 'The selected warehouse is not active.';
        }
        $alreadyOpen = DistributionSession::open()
            ->where('distribution_point_id', $point->id)
            ->where('assistance_cycle_id', $cycle->id)
            ->exists();
        if ($alreadyOpen) {
            $errors['distribution_point_id'] = 'A session for this cycle is already open at this point. Close it first.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DistributionSession::create([
            'code' => DistributionSession::nextCode(),
            'distribution_point_id' => $point->id,
            'assistance_cycle_id' => $cycle->id,
            'warehouse_id' => $warehouse->id,
            'session_date' => $data['session_date'],
            'status' => DistributionSessionStatus::Open,
            'opened_by' => $actor->id,
            'opened_at' => now(),
        ]);
    }

    public function closeSession(DistributionSession $session, User $actor, ?string $notes = null): DistributionSession
    {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This session is already closed.']);
        }

        $session->status = DistributionSessionStatus::Closed;
        $session->closed_by = $actor->id;
        $session->closed_at = now();
        $session->closing_notes = $notes;
        $session->save();

        return $session;
    }

    // ------------------------------------------------------------------
    // Verification
    // ------------------------------------------------------------------

    /**
     * Check a scanned token against the session's cycle.
     *
     * @return array{ok:bool, type:?string, message:string, household:?array, lines:array}
     */
    public function verify(DistributionSession $session, string $tokenUid): array
    {
        $check = $this->resolve($session, $tokenUid);
        if ($check['error']) {
            return $this->verification(false, $check['error'], $check['message'], $check['household'] ?? null);
        }

        $lines = $this->entitlementLines($session, $check['entitlements']);
        if (collect($lines)->sum('remaining') <= 0) {
            return $this->verification(false, DistributionExceptionType::AlreadyCollected,
                'This household has already collected its full entitlement for this cycle.', $check['household'], $lines);
        }

        return $this->verification(true, null, 'Entitlement verified.', $check['household'], $lines);
    }

    // ------------------------------------------------------------------
    // Issuance (online and replayed offline writes share this path)
    // ------------------------------------------------------------------

    /**
     * Record a handover.
     *
     * @param  array{token_uid:string, client_uuid?:?string, items?:array<int|string,float|string|null>, issued_at?:?string, offline?:bool, proxy_name?:?string, notes?:?string}  $payload
     * @return array{status:string, client_uuid:string, message:string, issuance:?DistributionIssuance, exceptions:array<int,string>}
     */
    public function issue(DistributionSession $session, array $payload, User $actor): array
    {
        $uuid = (string) ($payload['client_uuid'] ?? '');
        if ($uuid === '') {
            $uuid = (string) Str::uuid();
        } elseif (! Str::isUuid($uuid)) {
            throw ValidationException::withMessages(['client_uuid' => 'The write identifier is not a valid UUID.']);
        }
        $offline = (bool) ($payload['offline'] ?? false);
        $issuedAt = $this->issuedAt($session, $payload['issued_at'] ?? null, $offline);

        if ($previous = $this->previousResult($uuid)) {
            return $previous;
        }

        try {
            return DB::transaction(fn () => $this->doIssue($session, $payload, $actor, $uuid, $offline, $issuedAt));
        } catch (UniqueConstraintViolationException) {
            // Two replays of the same write raced each other: the other one won.
            return $this->previousResult($uuid) ?? $this->result('duplicate', $uuid, 'This write was already processed.');
        }
    }

    /**
     * Replay a batch of operations queued by an offline counter device.
     * Each operation is processed on its own, so one failure never blocks the others.
     *
     * @param  array<int, array<string,mixed>>  $operations
     * @return array<int, array<string,mixed>>
     */
    public function sync(DistributionSession $session, array $operations, User $actor): array
    {
        $results = [];
        foreach ($operations as $op) {
            $kind = $op['kind'] ?? 'issue';
            try {
                if ($kind === 'exception') {
                    $exception = $this->recordException($session, $op + ['offline' => true], $actor);
                    $results[] = ['client_uuid' => $op['client_uuid'] ?? null, 'status' => 'recorded', 'message' => 'Exception recorded: '.$exception->type->label()];
                } else {
                    $result = $this->issue($session, $op + ['offline' => true], $actor);
                    $results[] = $this->present($result);
                }
            } catch (ValidationException $e) {
                $results[] = ['client_uuid' => $op['client_uuid'] ?? null, 'status' => 'rejected', 'message' => collect($e->errors())->flatten()->first()];
            }
        }

        return $results;
    }

    /**
     * Manually record an exception (damaged card, identity mismatch, …) or replay one recorded offline.
     *
     * @param  array{type:string, details:string, token_uid?:?string, household_id?:?int, client_uuid?:?string, occurred_at?:?string, offline?:bool}  $data
     */
    public function recordException(DistributionSession $session, array $data, User $actor): DistributionException
    {
        $type = DistributionExceptionType::tryFrom((string) ($data['type'] ?? ''));
        if (! $type || ! in_array($type, DistributionExceptionType::manual(), true)) {
            throw ValidationException::withMessages(['type' => 'Choose a valid exception type.']);
        }
        $offline = (bool) ($data['offline'] ?? false);
        if (! $session->isOpen() && ! $offline) {
            throw ValidationException::withMessages(['status' => 'This session is closed.']);
        }
        if (! empty($data['client_uuid'])) {
            if (! Str::isUuid((string) $data['client_uuid'])) {
                throw ValidationException::withMessages(['client_uuid' => 'The write identifier is not a valid UUID.']);
            }
            $existing = DistributionException::where('client_uuid', $data['client_uuid'])->first();
            if ($existing) {
                return $existing; // replayed twice
            }
        }

        $householdId = $data['household_id'] ?? null;
        if (! $householdId && ! empty($data['token_uid'])) {
            $householdId = Token::where('token_uid', $this->normaliseUid($data['token_uid']))->value('household_id');
        }

        return DistributionException::create([
            'distribution_session_id' => $session->id,
            'household_id' => $householdId,
            'token_uid' => ! empty($data['token_uid']) ? $this->normaliseUid($data['token_uid']) : null,
            'type' => $type,
            'details' => trim((string) $data['details']),
            'client_uuid' => $data['client_uuid'] ?? null,
            'offline' => $offline,
            'recorded_by' => $actor->id,
            'occurred_at' => $this->issuedAt($session, $data['occurred_at'] ?? null, $offline),
        ]);
    }

    // ------------------------------------------------------------------
    // Reporting
    // ------------------------------------------------------------------

    /** Totals for the session page. */
    public function summary(DistributionSession $session): array
    {
        $issuanceIds = DistributionIssuance::where('distribution_session_id', $session->id)->pluck('id');

        $items = DistributionIssuanceLine::whereIn('distribution_issuance_id', $issuanceIds)
            ->selectRaw('item_id, SUM(quantity) as total')->groupBy('item_id')->pluck('total', 'item_id');
        $itemModels = Item::whereIn('id', $items->keys())->orderBy('name')->get();

        $eligible = $this->eligibleHouseholdIds($session->cycle)->count();
        $served = DistributionIssuance::where('distribution_session_id', $session->id)->distinct()->count('household_id');
        $servedInCycle = DistributionIssuance::whereIn('distribution_session_id',
            DistributionSession::where('assistance_cycle_id', $session->assistance_cycle_id)->select('id'))
            ->distinct()->count('household_id');

        return [
            'served' => $served,
            'served_in_cycle' => $servedInCycle,
            'eligible' => $eligible,
            'handovers' => $issuanceIds->count(),
            'offline_handovers' => DistributionIssuance::where('distribution_session_id', $session->id)->where('offline', true)->count(),
            'items' => $itemModels->map(fn (Item $item) => ['item' => $item, 'total' => round((float) $items[$item->id], 2)]),
            'exceptions' => DistributionException::where('distribution_session_id', $session->id)
                ->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type'),
        ];
    }

    /**
     * Everything a counter device needs to keep verifying while offline:
     * every active token of an entitled household with its remaining entitlement,
     * and the stock available in the session's warehouse.
     */
    public function manifest(DistributionSession $session): array
    {
        $entitlements = Entitlement::with(['household.block', 'household.activeToken'])
            ->where('assistance_cycle_id', $session->assistance_cycle_id)
            ->get()
            ->filter(fn (Entitlement $e) => $e->household?->isActive() && $e->household->activeToken);

        $issued = $this->issuedPerEntitlement($entitlements->pluck('id'));
        $items = Item::whereIn('id', $entitlements->pluck('item_id')->unique())->get()->keyBy('id');

        $households = [];
        foreach ($entitlements->groupBy('household_id') as $rows) {
            $household = $rows->first()->household;
            $households[$household->activeToken->token_uid] = [
                'household_id' => $household->id,
                'code' => $household->code,
                'head_name' => $household->head_name,
                'size' => $household->household_size,
                'block' => $household->block?->code,
                'lines' => $rows->map(fn (Entitlement $e) => [
                    'entitlement_id' => $e->id,
                    'item_id' => $e->item_id,
                    'entitled' => (float) $e->quantity,
                    'remaining' => round(max(0, (float) $e->quantity - ($issued[$e->id] ?? 0)), 2),
                ])->values()->all(),
            ];
        }

        return [
            'session' => ['id' => $session->id, 'code' => $session->code, 'status' => $session->status->value],
            'generated_at' => now()->toIso8601String(),
            'items' => $items->map(fn (Item $i) => ['name' => $i->name, 'unit' => $i->unit])->all(),
            'stock' => $items->keys()->mapWithKeys(fn ($id) => [$id => $this->availableStock($session->warehouse_id, $id)])->all(),
            'households' => $households,
        ];
    }

    /** Usable stock of an item in a warehouse: positive balances of batches that have not expired. */
    public function availableStock(int $warehouseId, int $itemId): float
    {
        return round($this->usableBatches($warehouseId, $itemId)->sum('balance'), 2);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function doIssue(DistributionSession $session, array $payload, User $actor, string $uuid, bool $offline, Carbon $issuedAt): array
    {
        $session = DistributionSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
        $tokenUid = (string) ($payload['token_uid'] ?? '');

        if (! $session->isOpen() && ! ($offline && $session->closed_at && $issuedAt->lte($session->closed_at))) {
            $this->exception($session, null, $tokenUid, DistributionExceptionType::SessionClosed,
                'Handover attempted after the session was closed.', $uuid, $offline, $actor, $issuedAt);

            return $this->result('rejected', $uuid, 'This session is closed.', null, [DistributionExceptionType::SessionClosed->value]);
        }

        $check = $this->resolve($session, $tokenUid, lock: true);
        if ($check['error']) {
            $this->exception($session, $check['household']['id'] ?? null, $tokenUid, $check['error'], $check['message'], $uuid, $offline, $actor, $issuedAt);

            return $this->result('rejected', $uuid, $check['message'], null, [$check['error']->value]);
        }

        /** @var Household $household */
        $household = $check['householdModel'];
        $requested = collect($payload['items'] ?? [])->mapWithKeys(fn ($qty, $itemId) => [(int) $itemId => $qty]);
        $issuedSoFar = $this->issuedPerEntitlement($check['entitlements']->pluck('id'));

        $issuance = DistributionIssuance::create([
            'distribution_session_id' => $session->id,
            'household_id' => $household->id,
            'token_id' => $check['token']->id,
            'client_uuid' => $uuid,
            'issued_by' => $actor->id,
            'issued_at' => $issuedAt,
            'synced_at' => $offline ? now() : null,
            'offline' => $offline,
            'proxy_name' => $payload['proxy_name'] ?? null,
            'notes' => $payload['notes'] ?? null,
        ]);

        $problems = [];
        $fullyCollected = true;
        foreach ($check['entitlements'] as $entitlement) {
            $remaining = round(max(0, (float) $entitlement->quantity - ($issuedSoFar[$entitlement->id] ?? 0)), 2);
            if ($remaining > 0) {
                $fullyCollected = false;
            }
            $want = $requested->isEmpty() ? $remaining : round((float) ($requested[$entitlement->item_id] ?? 0), 2);
            if ($want <= 0) {
                continue;
            }
            $unit = $entitlement->item->unit;
            if ($want > $remaining) {
                $problems[] = [DistributionExceptionType::OverEntitlement, sprintf(
                    '%s: %s %s requested but only %s %s remaining – limited to the remaining entitlement.',
                    $entitlement->item->name, $this->n($want), $unit, $this->n($remaining), $unit)];
                $want = $remaining;
            }
            if ($want <= 0) {
                continue;
            }

            $given = $this->issueFromBatches($session, $issuance, $entitlement, $want, $actor);
            if ($given < $want) {
                $problems[] = [DistributionExceptionType::StockShortage, sprintf(
                    '%s: %s %s due but only %s %s in stock at %s.',
                    $entitlement->item->name, $this->n($want), $unit, $this->n($given), $unit, $session->warehouse->code)];
            }
        }

        $issuance->load('lines.item');
        if ($issuance->lines->isEmpty()) {
            $issuance->delete(); // nothing was handed over: keep only the exception trail
            if ($fullyCollected || ! $problems) {
                $problems = [[DistributionExceptionType::AlreadyCollected,
                    'Household '.$household->code.' has already collected its full entitlement for this cycle.']];
            }
            foreach ($problems as [$type, $message]) {
                $this->exception($session, $household->id, $tokenUid, $type, $message, $uuid, $offline, $actor, $issuedAt);
            }

            return $this->result('rejected', $uuid, $problems[0][1], null, array_map(fn ($p) => $p[0]->value, $problems));
        }

        foreach ($problems as [$type, $message]) {
            $this->exception($session, $household->id, $tokenUid, $type, $message, $uuid, $offline, $actor, $issuedAt);
        }

        return $this->result($problems ? 'partial' : 'issued', $uuid,
            ($problems ? 'Partly issued to ' : 'Issued to ').$household->code.'.', $issuance, array_map(fn ($p) => $p[0]->value, $problems));
    }

    /** Issue a quantity of one entitlement, first-expiry-first-out across the warehouse's batches. */
    private function issueFromBatches(DistributionSession $session, DistributionIssuance $issuance, Entitlement $entitlement, float $quantity, User $actor): float
    {
        $given = 0.0;
        foreach ($this->usableBatches($session->warehouse_id, $entitlement->item_id) as ['batch' => $batch, 'balance' => $balance]) {
            $take = round(min($quantity - $given, $balance), 2);
            if ($take <= 0) {
                continue;
            }
            $movement = $this->stock->issue($batch, $take, $actor, $issuance,
                sprintf('Distribution %s · %s', $session->code, $issuance->household->code ?? 'household'));
            DistributionIssuanceLine::create([
                'distribution_issuance_id' => $issuance->id,
                'entitlement_id' => $entitlement->id,
                'item_id' => $entitlement->item_id,
                'stock_batch_id' => $batch->id,
                'quantity' => $take,
                'stock_movement_id' => $movement->id,
            ]);
            $given = round($given + $take, 2);
            if ($given >= $quantity) {
                break;
            }
        }

        return $given;
    }

    /** @return Collection<int, array{batch: StockBatch, balance: float}> FEFO order */
    private function usableBatches(int $warehouseId, int $itemId): Collection
    {
        $batches = StockBatch::with('item')->where('warehouse_id', $warehouseId)->where('item_id', $itemId)
            ->where(fn ($q) => $q->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', Carbon::today()))
            ->fefo()->get();
        $sums = StockMovement::whereIn('stock_batch_id', $batches->pluck('id'))
            ->selectRaw('stock_batch_id, SUM(quantity) as balance')->groupBy('stock_batch_id')->pluck('balance', 'stock_batch_id');

        return $batches->map(fn (StockBatch $b) => ['batch' => $b, 'balance' => round((float) ($sums[$b->id] ?? 0), 2)])
            ->filter(fn ($row) => $row['balance'] > 0)->values();
    }

    /**
     * Resolve a scanned token to a household and its entitlements in the session's cycle.
     *
     * @return array{error:?DistributionExceptionType, message:string, household?:?array, householdModel?:Household, token?:Token, entitlements?:Collection}
     */
    private function resolve(DistributionSession $session, string $tokenUid, bool $lock = false): array
    {
        $uid = $this->normaliseUid($tokenUid);
        if ($uid === '') {
            return ['error' => DistributionExceptionType::UnknownToken, 'message' => 'No card was scanned.'];
        }

        $token = Token::with('household.block')->where('token_uid', $uid)->first();
        if (! $token) {
            return ['error' => DistributionExceptionType::UnknownToken, 'message' => 'This card is not registered in ReliefGrid.'];
        }

        $household = $token->household;
        $summary = $this->householdSummary($household);
        if (! $token->isActive()) {
            return ['error' => DistributionExceptionType::InactiveToken, 'household' => $summary,
                'message' => sprintf('This card is %s. Ask for the household\'s current card.', strtolower($token->status->label()))];
        }
        if (! $household->isActive()) {
            return ['error' => DistributionExceptionType::InactiveHousehold, 'household' => $summary,
                'message' => 'Household '.$household->code.' is inactive and cannot collect assistance.'];
        }

        $query = Entitlement::with('item')
            ->where('assistance_cycle_id', $session->assistance_cycle_id)
            ->where('household_id', $household->id)
            ->orderBy('item_id');
        if ($lock) {
            $query->lockForUpdate(); // serialises concurrent handovers for the same household
        }
        $entitlements = $query->get();
        if ($entitlements->isEmpty()) {
            return ['error' => DistributionExceptionType::NotEntitled, 'household' => $summary,
                'message' => 'Household '.$household->code.' has no entitlement in this assistance cycle.'];
        }

        return ['error' => null, 'message' => 'ok', 'household' => $summary, 'householdModel' => $household,
            'token' => $token, 'entitlements' => $entitlements];
    }

    private function entitlementLines(DistributionSession $session, Collection $entitlements): array
    {
        $issued = $this->issuedPerEntitlement($entitlements->pluck('id'));

        return $entitlements->map(fn (Entitlement $e) => [
            'entitlement_id' => $e->id,
            'item_id' => $e->item_id,
            'item' => $e->item->name,
            'unit' => $e->item->unit,
            'entitled' => (float) $e->quantity,
            'issued' => round((float) ($issued[$e->id] ?? 0), 2),
            'remaining' => round(max(0, (float) $e->quantity - ($issued[$e->id] ?? 0)), 2),
            'available' => $this->availableStock($session->warehouse_id, $e->item_id),
        ])->values()->all();
    }

    /** @return Collection<int,float> entitlement_id => quantity already handed over (all sessions) */
    private function issuedPerEntitlement(Collection $entitlementIds): Collection
    {
        return DistributionIssuanceLine::whereIn('entitlement_id', $entitlementIds)
            ->selectRaw('entitlement_id, SUM(quantity) as total')->groupBy('entitlement_id')
            ->pluck('total', 'entitlement_id')->map(fn ($v) => round((float) $v, 2));
    }

    private function eligibleHouseholdIds(AssistanceCycle $cycle): Collection
    {
        return Entitlement::where('assistance_cycle_id', $cycle->id)->distinct()->pluck('household_id');
    }

    /** A replayed write gets back the outcome of its first processing. */
    private function previousResult(string $uuid): ?array
    {
        $issuance = DistributionIssuance::with('lines.item', 'household')->where('client_uuid', $uuid)->first();
        if ($issuance) {
            return $this->result('duplicate', $uuid, 'Already recorded for '.$issuance->household->code.' – not issued again.', $issuance);
        }
        $exception = DistributionException::where('client_uuid', $uuid)->orderBy('id')->first();
        if ($exception) {
            return $this->result('duplicate', $uuid, 'Already processed earlier: '.$exception->details, null, [$exception->type->value]);
        }

        return null;
    }

    private function issuedAt(DistributionSession $session, ?string $value, bool $offline): Carbon
    {
        if (! $offline || ! $value) {
            return now();
        }
        try {
            $at = Carbon::parse($value);
        } catch (\Throwable) {
            return now();
        }
        // A device clock can drift: never accept times in the future or before the session opened.
        if ($at->isFuture()) {
            return now();
        }

        return $at->lt($session->opened_at) ? $session->opened_at->copy() : $at;
    }

    private function exception(DistributionSession $session, ?int $householdId, ?string $tokenUid, DistributionExceptionType $type, string $details, ?string $uuid, bool $offline, User $actor, Carbon $at): void
    {
        DistributionException::create([
            'distribution_session_id' => $session->id,
            'household_id' => $householdId,
            'token_uid' => $tokenUid !== null && $tokenUid !== '' ? $this->normaliseUid($tokenUid) : null,
            'type' => $type,
            'details' => $details,
            'client_uuid' => $uuid,
            'offline' => $offline,
            'recorded_by' => $actor->id,
            'occurred_at' => $at,
        ]);
    }

    private function householdSummary(Household $household): array
    {
        return [
            'id' => $household->id,
            'code' => $household->code,
            'head_name' => $household->head_name,
            'size' => $household->household_size,
            'block' => $household->block?->code,
        ];
    }

    private function verification(bool $ok, ?DistributionExceptionType $type, string $message, ?array $household, array $lines = []): array
    {
        return ['ok' => $ok, 'type' => $type?->value, 'type_label' => $type?->label(), 'message' => $message, 'household' => $household, 'lines' => $lines];
    }

    private function result(string $status, string $uuid, string $message, ?DistributionIssuance $issuance = null, array $exceptions = []): array
    {
        return ['status' => $status, 'client_uuid' => $uuid, 'message' => $message, 'issuance' => $issuance, 'exceptions' => $exceptions];
    }

    /** JSON-friendly version of an issue() result. */
    public function present(array $result): array
    {
        $issuance = $result['issuance'];

        return [
            'status' => $result['status'],
            'client_uuid' => $result['client_uuid'],
            'message' => $result['message'],
            'exceptions' => $result['exceptions'],
            'household' => $issuance?->household?->code,
            'lines' => $issuance ? $issuance->lines->groupBy('item_id')->map(fn ($rows) => [
                'item_id' => $rows->first()->item_id,
                'item' => $rows->first()->item->name,
                'unit' => $rows->first()->item->unit,
                'quantity' => round((float) $rows->sum('quantity'), 2),
            ])->values()->all() : [],
        ];
    }

    private function normaliseUid(string $uid): string
    {
        return strtoupper(trim($uid));
    }

    private function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
