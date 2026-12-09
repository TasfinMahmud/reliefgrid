<?php

namespace App\Services;

use App\Enums\ReferralStatus;
use App\Enums\ReferralUrgency;
use App\Models\Household;
use App\Models\PartnerService;
use App\Models\Referral;
use App\Models\ReferralEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 9 – Referral management.
 *
 * A referral sends one person to a Feature 8 partner service and follows it until the
 * partner has answered and the service is delivered. Consent to share the person's data
 * is recorded on the referral; the urgency sets a feedback deadline, and referrals the
 * partner has not answered by then are listed as overdue. Daily capacity of the service
 * produces a warning, never a block.
 */
class ReferralService
{
    /** @param array<string,mixed> $data */
    public function create(array $data, User $actor): Referral
    {
        $service = PartnerService::with('partner')->findOrFail($data['partner_service_id']);
        if (! $service->isActive()) {
            throw ValidationException::withMessages(['partner_service_id' => 'This service is not accepting people at the moment.']);
        }
        if (empty($data['consent_given'])) {
            throw ValidationException::withMessages(['consent_given' => 'The person must agree to their details being shared with the partner.']);
        }
        $urgency = ReferralUrgency::from($data['urgency']);
        $referredAt = isset($data['referred_at']) ? Carbon::parse($data['referred_at']) : now();

        $household = ! empty($data['household_id']) ? Household::find($data['household_id']) : null;
        if ($household && empty($data['block_id'])) {
            $data['block_id'] = $household->block_id;
        }

        return DB::transaction(function () use ($data, $service, $urgency, $referredAt, $actor, $household) {
            $referral = Referral::create([
                'code' => Referral::nextCode(),
                'partner_service_id' => $service->id,
                'household_id' => $household?->id,
                'block_id' => $data['block_id'] ?? null,
                'grievance_id' => $data['grievance_id'] ?? null,
                'person_name' => $data['person_name'],
                'person_age' => $data['person_age'] ?? null,
                'person_sex' => $data['person_sex'] ?? null,
                'contact' => $data['contact'] ?? null,
                'urgency' => $urgency,
                'reason' => $data['reason'],
                'consent_given' => true,
                'consent_recorded_at' => now(),
                'status' => ReferralStatus::Pending,
                'referred_by' => $actor->id,
                'referred_at' => $referredAt,
                'feedback_due_at' => $referredAt->copy()->addDays($urgency->feedbackDays()),
            ]);
            $this->log($referral, $actor, 'referred', sprintf('Referred to %s (%s). %s: partner reply due by %s.',
                $service->name, $service->partner->name, $urgency->label(), $referral->feedback_due_at->format('d M Y H:i')), $referredAt);

            return $referral;
        });
    }

    /** The partner accepted (or declined) the referral. */
    public function decide(Referral $referral, bool $accepted, ?string $feedback, User $actor): Referral
    {
        $this->assertStatus($referral, [ReferralStatus::Pending], 'Only a pending referral can be answered.');
        $referral->fill([
            'status' => $accepted ? ReferralStatus::Accepted : ReferralStatus::Declined,
            'answered_at' => now(),
            'partner_feedback' => $feedback,
        ]);
        if (! $accepted) {
            $referral->closed_at = now();
            $referral->closed_by = $actor->id;
        }
        $referral->save();
        $this->log($referral, $actor, $accepted ? 'accepted' : 'declined', $feedback ?: ($accepted ? 'Partner accepted the referral.' : 'Partner declined the referral.'));

        return $referral;
    }

    /** The person has started receiving the service. */
    public function start(Referral $referral, ?string $note, User $actor): Referral
    {
        $this->assertStatus($referral, [ReferralStatus::Accepted, ReferralStatus::Pending], 'This referral cannot be started.');
        if ($referral->status === ReferralStatus::Pending) {
            $referral->answered_at = now(); // walk-in accepted on the spot
        }
        $referral->fill(['status' => ReferralStatus::InService, 'service_started_at' => now()])->save();
        $this->log($referral, $actor, 'started', $note ?: 'First appointment attended.');

        return $referral;
    }

    public function complete(Referral $referral, string $outcome, User $actor): Referral
    {
        $this->assertStatus($referral, [ReferralStatus::InService, ReferralStatus::Accepted], 'Only an accepted or ongoing referral can be completed.');
        $referral->fill(['status' => ReferralStatus::Completed, 'outcome' => $outcome, 'closed_at' => now(), 'closed_by' => $actor->id])->save();
        $this->log($referral, $actor, 'completed', $outcome);

        return $referral;
    }

    /** Closed without the service being delivered (person not reached, moved, refused…). */
    public function close(Referral $referral, string $reason, User $actor): Referral
    {
        if (! $referral->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This referral is already closed.']);
        }
        $referral->fill(['status' => ReferralStatus::Closed, 'outcome' => $reason, 'closed_at' => now(), 'closed_by' => $actor->id])->save();
        $this->log($referral, $actor, 'closed', $reason);

        return $referral;
    }

    public function note(Referral $referral, string $note, User $actor): Referral
    {
        $this->log($referral, $actor, 'note', $note);

        return $referral;
    }

    /**
     * How full the service is today: referrals made today against its daily capacity.
     *
     * @return array{today: int, capacity: int|null, full: bool}
     */
    public function capacity(PartnerService $service, ?Carbon $day = null): array
    {
        $day ??= now();
        $today = Referral::where('partner_service_id', $service->id)->whereDate('referred_at', $day->toDateString())
            ->whereNotIn('status', [ReferralStatus::Declined->value, ReferralStatus::Closed->value])->count();

        return ['today' => $today, 'capacity' => $service->daily_capacity, 'full' => $service->daily_capacity !== null && $today >= $service->daily_capacity];
    }

    private function assertStatus(Referral $referral, array $allowed, string $message): void
    {
        if (! in_array($referral->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }

    private function log(Referral $referral, ?User $actor, string $type, string $note, ?Carbon $at = null): void
    {
        ReferralEvent::create(['referral_id' => $referral->id, 'user_id' => $actor?->id, 'type' => $type, 'note' => $note, 'created_at' => $at ?? now()]);
    }
}
