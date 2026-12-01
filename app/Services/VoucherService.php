<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Enums\TokenStatus;
use App\Enums\VoucherProgrammeStatus;
use App\Enums\VoucherStatus;
use App\Models\AssistanceCycle;
use App\Models\Entitlement;
use App\Models\Household;
use App\Models\Token;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorClaim;
use App\Models\Voucher;
use App\Models\VoucherProgramme;
use App\Models\VoucherRedemption;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 16 – Cash and voucher assistance.
 *
 * Business rules
 *  - Vouchers go only to households entitled in an active assistance cycle (Feature 2),
 *    one per household per programme; the value follows the programme's size rule.
 *  - A voucher is redeemed by scanning its code at a registered, active vendor, within the
 *    validity window, never for more than its remaining balance (partial redemptions allowed).
 *    Optionally the household's card (Feature 1 token) is scanned too and must match.
 *  - Vendors are paid in claim batches. A claim takes every unclaimed redemption of the vendor
 *    in the period; when the vendor's invoice differs from the verified total it is raised for
 *    review. Only the verified amount is ever paid, and the person who submitted a claim cannot
 *    review or settle it.
 */
class VoucherService
{
    // ------------------------------------------------------------------
    // Programmes
    // ------------------------------------------------------------------

    /** @param array<string,mixed> $data */
    public function createProgramme(array $data, User $actor): VoucherProgramme
    {
        $cycle = AssistanceCycle::findOrFail($data['assistance_cycle_id']);
        if (! $cycle->isActive()) {
            throw ValidationException::withMessages(['assistance_cycle_id' => 'Vouchers can only be planned for an active assistance cycle.']);
        }
        if ((float) $data['base_value'] + (float) $data['per_member_value'] <= 0) {
            throw ValidationException::withMessages(['base_value' => 'The voucher value rule gives every household zero.']);
        }

        return VoucherProgramme::create($data + [
            'code' => VoucherProgramme::nextCode(),
            'currency' => 'BDT',
            'status' => VoucherProgrammeStatus::Draft,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * Who would receive a voucher and for how much.
     *
     * @return array{rows: Collection, households: int, total: float}
     */
    public function preview(VoucherProgramme $programme): array
    {
        $sizes = Entitlement::where('assistance_cycle_id', $programme->assistance_cycle_id)
            ->selectRaw('household_id, MAX(household_size_at_activation) as size')
            ->groupBy('household_id')->pluck('size', 'household_id');

        $households = Household::with('block')->active()->whereIn('id', $sizes->keys())->orderBy('code')->get();
        $rows = $households->map(fn (Household $h) => [
            'household' => $h,
            'size' => (int) $sizes[$h->id],
            'value' => $programme->valueFor((int) $sizes[$h->id]),
        ]);

        return ['rows' => $rows, 'households' => $rows->count(), 'total' => round($rows->sum('value'), 2)];
    }

    public function issue(VoucherProgramme $programme, User $actor): VoucherProgramme
    {
        if (! $programme->isDraft()) {
            throw ValidationException::withMessages(['status' => 'Only a draft programme can be issued.']);
        }
        if (! $programme->cycle->isActive()) {
            throw ValidationException::withMessages(['status' => 'The assistance cycle is no longer active.']);
        }
        if ($programme->valid_until->lt(Carbon::today())) {
            throw ValidationException::withMessages(['valid_until' => 'The validity period has already ended.']);
        }
        $preview = $this->preview($programme);
        if ($preview['households'] === 0) {
            throw ValidationException::withMessages(['status' => 'No active household is entitled in this cycle.']);
        }

        return DB::transaction(function () use ($programme, $actor, $preview) {
            foreach ($preview['rows'] as $row) {
                Voucher::create([
                    'voucher_programme_id' => $programme->id,
                    'household_id' => $row['household']->id,
                    'code' => Voucher::generateCode(),
                    'value' => $row['value'],
                    'status' => VoucherStatus::Active,
                    'issued_at' => now(),
                ]);
            }
            $programme->update(['status' => VoucherProgrammeStatus::Issued, 'issued_by' => $actor->id, 'issued_at' => now()]);

            return $programme;
        });
    }

    public function close(VoucherProgramme $programme, User $actor): VoucherProgramme
    {
        if (! $programme->isIssued()) {
            throw ValidationException::withMessages(['status' => 'Only an issued programme can be closed.']);
        }
        $programme->update(['status' => VoucherProgrammeStatus::Closed, 'closed_by' => $actor->id, 'closed_at' => now()]);

        return $programme;
    }

    public function cancelVoucher(Voucher $voucher, string $reason, User $actor): Voucher
    {
        if ($voucher->status !== VoucherStatus::Active) {
            throw ValidationException::withMessages(['status' => 'Only an active voucher can be cancelled.']);
        }
        $voucher->update(['status' => VoucherStatus::Cancelled, 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancel_reason' => $reason]);

        return $voucher;
    }

    /** @return array{vouchers:int, value:float, redeemed:float, outstanding:float, fully_redeemed:int, cancelled:int} */
    public function programmeTotals(VoucherProgramme $programme): array
    {
        $ids = fn (?VoucherStatus $status = null) => Voucher::where('voucher_programme_id', $programme->id)
            ->when($status, fn ($q) => $q->where('status', $status->value))->select('id');
        $value = fn (?VoucherStatus $status = null) => (float) Voucher::whereIn('id', $ids($status))->sum('value');
        $redeemed = fn (?VoucherStatus $status = null) => (float) VoucherRedemption::whereIn('voucher_id', $ids($status))->sum('amount');

        return [
            'vouchers' => Voucher::whereIn('id', $ids())->count(),
            'value' => round($value() - $value(VoucherStatus::Cancelled) + $redeemed(VoucherStatus::Cancelled), 2),
            'redeemed' => round($redeemed(), 2),
            // still spendable: balance left on active vouchers
            'outstanding' => round($value(VoucherStatus::Active) - $redeemed(VoucherStatus::Active), 2),
            'fully_redeemed' => Voucher::whereIn('id', $ids(VoucherStatus::Redeemed))->count(),
            'cancelled' => Voucher::whereIn('id', $ids(VoucherStatus::Cancelled))->count(),
        ];
    }

    // ------------------------------------------------------------------
    // Redemption
    // ------------------------------------------------------------------

    /**
     * Check a scanned voucher code.
     *
     * @return array{ok:bool, message:string, voucher:?Voucher, balance:float}
     */
    public function verify(string $code): array
    {
        $voucher = Voucher::with(['programme', 'household.block'])->where('code', strtoupper(trim($code)))->first();
        if (! $voucher) {
            return ['ok' => false, 'message' => 'This voucher code does not exist.', 'voucher' => null, 'balance' => 0.0];
        }
        $balance = $voucher->balance();
        $problem = match (true) {
            $voucher->status === VoucherStatus::Cancelled => 'This voucher was cancelled: '.$voucher->cancel_reason,
            $voucher->status === VoucherStatus::Redeemed || $balance <= 0 => 'This voucher has already been fully redeemed.',
            ! $voucher->programme->isIssued() => 'The voucher programme is '.strtolower($voucher->programme->status->label()).'.',
            Carbon::today()->lt($voucher->programme->valid_from) => 'This voucher is valid from '.$voucher->programme->valid_from->format('d M Y').'.',
            Carbon::today()->gt($voucher->programme->valid_until) => 'This voucher expired on '.$voucher->programme->valid_until->format('d M Y').'.',
            ! $voucher->household->isActive() => 'The household is inactive.',
            default => null,
        };

        return ['ok' => $problem === null, 'message' => $problem ?? 'Valid voucher.', 'voucher' => $voucher, 'balance' => $balance];
    }

    public function redeem(string $code, Vendor $vendor, float $amount, User $actor, ?string $tokenUid = null): VoucherRedemption
    {
        $amount = round($amount, 2);
        if (! $vendor->is_active) {
            throw ValidationException::withMessages(['vendor_id' => 'This vendor is not active and cannot accept vouchers.']);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be greater than zero.']);
        }

        return DB::transaction(function () use ($code, $vendor, $amount, $actor, $tokenUid) {
            $check = $this->verify($code);
            if (! $check['ok']) {
                throw ValidationException::withMessages(['code' => $check['message']]);
            }
            /** @var Voucher $voucher */
            $voucher = Voucher::whereKey($check['voucher']->id)->lockForUpdate()->first(); // one redemption at a time
            $balance = $voucher->balance();
            if ($amount > $balance) {
                throw ValidationException::withMessages(['amount' => sprintf('Only %s is left on this voucher.', $check['voucher']->programme->money($balance))]);
            }

            $tokenChecked = false;
            if ($tokenUid !== null && trim($tokenUid) !== '') {
                $token = Token::where('token_uid', strtoupper(trim($tokenUid)))->first();
                if (! $token || $token->household_id !== $voucher->household_id || $token->status !== TokenStatus::Active) {
                    throw ValidationException::withMessages(['token_uid' => 'The household card does not match this voucher.']);
                }
                $tokenChecked = true;
            }

            $redemption = VoucherRedemption::create([
                'voucher_id' => $voucher->id,
                'vendor_id' => $vendor->id,
                'amount' => $amount,
                'redeemed_at' => now(),
                'recorded_by' => $actor->id,
                'token_checked' => $tokenChecked,
            ]);

            if (round($balance - $amount, 2) <= 0) {
                $voucher->update(['status' => VoucherStatus::Redeemed]);
            }

            return $redemption;
        });
    }

    // ------------------------------------------------------------------
    // Vendor claims
    // ------------------------------------------------------------------

    /** @return array{count:int, total:float} */
    public function unclaimedFor(Vendor $vendor, ?string $from = null, ?string $to = null): array
    {
        $query = $this->unclaimedQuery($vendor, $from, $to);

        return ['count' => (clone $query)->count(), 'total' => round((float) (clone $query)->sum('amount'), 2)];
    }

    /** @param array{vendor_id:int, claimed_amount:float|string, period_to:string, period_from?:?string, invoice_reference?:?string} $data */
    public function submitClaim(array $data, User $actor): VendorClaim
    {
        $vendor = Vendor::findOrFail($data['vendor_id']);

        return DB::transaction(function () use ($vendor, $data, $actor) {
            $redemptions = $this->unclaimedQuery($vendor, $data['period_from'] ?? null, $data['period_to'])->lockForUpdate()->get();
            if ($redemptions->isEmpty()) {
                throw ValidationException::withMessages(['period_to' => 'This vendor has no unclaimed redemptions in the selected period.']);
            }
            $verified = round((float) $redemptions->sum('amount'), 2);
            $claimed = round((float) $data['claimed_amount'], 2);
            $difference = round($claimed - $verified, 2);

            $claim = VendorClaim::create([
                'code' => VendorClaim::nextCode(),
                'vendor_id' => $vendor->id,
                'period_from' => $data['period_from'] ?? null,
                'period_to' => $data['period_to'],
                'claimed_amount' => $claimed,
                'verified_amount' => $verified,
                'difference' => $difference,
                'redemption_count' => $redemptions->count(),
                'invoice_reference' => $data['invoice_reference'] ?? null,
                'status' => abs($difference) < 0.01 ? ClaimStatus::Reconciled : ClaimStatus::Discrepancy,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ]);
            VoucherRedemption::whereIn('id', $redemptions->pluck('id'))->update(['vendor_claim_id' => $claim->id]);

            return $claim;
        });
    }

    /** Accept a claim with a discrepancy: only the verified amount will be paid. */
    public function approveClaim(VendorClaim $claim, string $note, User $actor): VendorClaim
    {
        $this->assertReviewer($claim, $actor);
        if ($claim->status !== ClaimStatus::Discrepancy) {
            throw ValidationException::withMessages(['status' => 'Only a claim with a discrepancy needs approval.']);
        }
        $claim->update(['status' => ClaimStatus::Approved, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note]);

        return $claim;
    }

    /** Reject a claim: its redemptions are released so the vendor can submit a corrected claim. */
    public function rejectClaim(VendorClaim $claim, string $note, User $actor): VendorClaim
    {
        $this->assertReviewer($claim, $actor);
        if (! in_array($claim->status, [ClaimStatus::Reconciled, ClaimStatus::Discrepancy, ClaimStatus::Approved], true)) {
            throw ValidationException::withMessages(['status' => 'This claim can no longer be rejected.']);
        }

        return DB::transaction(function () use ($claim, $note, $actor) {
            VoucherRedemption::where('vendor_claim_id', $claim->id)->update(['vendor_claim_id' => null]);
            $claim->update(['status' => ClaimStatus::Rejected, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note]);

            return $claim;
        });
    }

    public function settle(VendorClaim $claim, string $paymentReference, User $actor): VendorClaim
    {
        $this->assertReviewer($claim, $actor);
        if (! $claim->status->isPayable()) {
            throw ValidationException::withMessages(['status' => 'Only a reconciled or approved claim can be settled.']);
        }
        // Re-check the batch against the ledger of redemptions right before paying.
        $verified = round((float) VoucherRedemption::where('vendor_claim_id', $claim->id)->sum('amount'), 2);
        if (abs($verified - (float) $claim->verified_amount) >= 0.01) {
            throw ValidationException::withMessages(['status' => 'The redemptions in this claim changed since it was submitted. Reject it and submit again.']);
        }

        $claim->update([
            'status' => ClaimStatus::Settled,
            'settled_by' => $actor->id,
            'settled_at' => now(),
            'settled_amount' => $verified,
            'payment_reference' => $paymentReference,
        ]);

        return $claim;
    }

    private function assertReviewer(VendorClaim $claim, User $actor): void
    {
        if ($claim->submitted_by === $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['status' => 'A claim must be reviewed and paid by someone other than the person who submitted it.']);
        }
    }

    private function unclaimedQuery(Vendor $vendor, ?string $from, ?string $to)
    {
        return VoucherRedemption::where('vendor_id', $vendor->id)
            ->whereNull('vendor_claim_id')
            ->when($from, fn ($q) => $q->where('redeemed_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to, fn ($q) => $q->where('redeemed_at', '<=', Carbon::parse($to)->endOfDay()));
    }
}
