<?php

namespace App\Services;

use App\Enums\GrievanceStatus;
use App\Enums\GrievanceUrgency;
use App\Enums\Role;
use App\Models\Grievance;
use App\Models\GrievanceAction;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 11 – Grievance resolution and accountability loop.
 *
 * Business rules
 *  - Every case gets a response deadline from its urgency (critical 24 h … low 14 days).
 *  - Everything done on a case is a timestamped, append-only action.
 *  - When the deadline passes without a response the case escalates automatically
 *    (scheduled command `grievances:escalate`): level 1 goes to a coordinator, level 2
 *    to an administrator, each with a fresh 24-hour deadline.
 *  - A case can only be closed once a response has been delivered back to the complainant.
 */
class GrievanceService
{
    public const ESCALATION_HOURS = 24;

    public const MAX_ESCALATION_LEVEL = 2;

    /** @param array<string,mixed> $data */
    public function receive(array $data, User $actor): Grievance
    {
        $urgency = GrievanceUrgency::from($data['urgency']);
        $receivedAt = isset($data['received_at']) ? Carbon::parse($data['received_at']) : now();

        if (! empty($data['household_id']) && empty($data['block_id'])) {
            $data['block_id'] = Household::whereKey($data['household_id'])->value('block_id');
        }
        if (! empty($data['anonymous'])) {
            $data['complainant_name'] = null;
            $data['complainant_contact'] = null;
            $data['household_id'] = null;
        }

        return DB::transaction(function () use ($data, $urgency, $receivedAt, $actor) {
            $grievance = Grievance::create([
                'code' => Grievance::nextCode(),
                'channel' => $data['channel'],
                'language' => $data['language'] ?? 'bn',
                'category' => $data['category'],
                'urgency' => $urgency,
                'subject' => $data['subject'],
                'description' => $data['description'],
                'household_id' => $data['household_id'] ?? null,
                'block_id' => $data['block_id'] ?? null,
                'anonymous' => (bool) ($data['anonymous'] ?? false),
                'complainant_name' => $data['complainant_name'] ?? null,
                'complainant_contact' => $data['complainant_contact'] ?? null,
                'status' => GrievanceStatus::Open,
                'received_by' => $actor->id,
                'received_at' => $receivedAt,
                'due_at' => $receivedAt->copy()->addHours($urgency->slaHours()),
            ]);
            $this->log($grievance, $actor, 'received', sprintf('Received via %s. %s urgency: response due by %s.',
                strtolower(Grievance::CHANNELS[$grievance->channel] ?? $grievance->channel), $urgency->label(), $grievance->due_at->format('d M Y H:i')));

            if (! empty($data['assigned_to'])) {
                $this->assign($grievance, User::findOrFail($data['assigned_to']), $actor);
            }

            return $grievance;
        });
    }

    public function assign(Grievance $grievance, User $officer, User $actor, ?string $note = null): Grievance
    {
        $this->assertNotClosed($grievance);
        if (! $officer->is_active) {
            throw ValidationException::withMessages(['assigned_to' => 'Cases can only be assigned to active staff.']);
        }
        if ($grievance->assigned_to === $officer->id) {
            throw ValidationException::withMessages(['assigned_to' => 'The case is already assigned to '.$officer->name.'.']);
        }

        $previous = $grievance->assignee;
        $grievance->assigned_to = $officer->id;
        $grievance->assigned_at = now();
        if ($grievance->status === GrievanceStatus::Open) {
            $grievance->status = GrievanceStatus::Assigned;
        }
        $grievance->save();

        $this->log($grievance, $actor, $previous ? 'reassigned' : 'assigned',
            ($previous ? "Reassigned from {$previous->name} to {$officer->name}." : "Assigned to {$officer->name}.").($note ? ' '.$note : ''));

        return $grievance;
    }

    /** An action taken (or a plain note) on the case, by the assigned officer or management. */
    public function recordAction(Grievance $grievance, string $note, User $actor, bool $isAction = true): Grievance
    {
        $this->assertNotClosed($grievance);
        if ($isAction && $grievance->status === GrievanceStatus::Assigned) {
            $grievance->status = GrievanceStatus::InProgress;
            $grievance->save();
        }
        $this->log($grievance, $actor, $isAction ? 'action' : 'note', $note);

        return $grievance;
    }

    /** @param array{response_text:string, response_channel:string, response_delivered_at?:?string} $data */
    public function recordResponse(Grievance $grievance, array $data, User $actor): Grievance
    {
        if (! in_array($grievance->status->value, GrievanceStatus::awaitingResponse(), true)) {
            throw ValidationException::withMessages(['status' => 'A response has already been recorded for this case.']);
        }
        if (! $grievance->assigned_to) {
            throw ValidationException::withMessages(['status' => 'Assign the case to an officer before recording a response.']);
        }
        $deliveredAt = ! empty($data['response_delivered_at']) ? Carbon::parse($data['response_delivered_at']) : now();
        if ($deliveredAt->isFuture() || $deliveredAt->lt($grievance->received_at->copy()->startOfMinute())) { // forms send minutes only
            throw ValidationException::withMessages(['response_delivered_at' => 'The delivery time must be between receiving the complaint and now.']);
        }

        $grievance->fill([
            'response_text' => $data['response_text'],
            'response_channel' => $data['response_channel'],
            'response_delivered_at' => $deliveredAt,
            'response_recorded_by' => $actor->id,
            'status' => GrievanceStatus::Responded,
        ])->save();

        $late = $deliveredAt->gt($grievance->due_at);
        $this->log($grievance, $actor, 'response_recorded', sprintf('Response delivered to the complainant (%s)%s: %s',
            strtolower(Grievance::RESPONSE_CHANNELS[$data['response_channel']] ?? $data['response_channel']),
            $late ? ', after the deadline' : ', within the deadline', $data['response_text']));

        return $grievance;
    }

    public function close(Grievance $grievance, User $actor, ?string $note = null): Grievance
    {
        if ($grievance->status !== GrievanceStatus::Responded || ! $grievance->response_text || ! $grievance->response_delivered_at) {
            throw ValidationException::withMessages(['status' => 'A case can only be closed after a response has been delivered back to the complainant.']);
        }
        $grievance->fill(['status' => GrievanceStatus::Closed, 'closed_by' => $actor->id, 'closed_at' => now(), 'closure_note' => $note])->save();
        $this->log($grievance, $actor, 'closed', $note ? 'Closed: '.$note : 'Closed.');

        return $grievance;
    }

    /** The complainant is not satisfied: reopen with a fresh deadline. The old response stays in the trail. */
    public function reopen(Grievance $grievance, string $reason, User $actor): Grievance
    {
        if (! in_array($grievance->status, [GrievanceStatus::Closed, GrievanceStatus::Responded], true)) {
            throw ValidationException::withMessages(['status' => 'Only a responded or closed case can be reopened.']);
        }
        $grievance->fill([
            'status' => $grievance->assigned_to ? GrievanceStatus::InProgress : GrievanceStatus::Open,
            'due_at' => now()->addHours($grievance->urgency->slaHours()),
            'response_text' => null,
            'response_channel' => null,
            'response_delivered_at' => null,
            'response_recorded_by' => null,
            'closed_by' => null,
            'closed_at' => null,
            'closure_note' => null,
        ])->save();
        $this->log($grievance, $actor, 'reopened', 'Reopened: '.$reason.' New deadline '.$grievance->due_at->format('d M Y H:i').'.');

        return $grievance;
    }

    /**
     * Escalate every case whose response deadline has passed.
     * Run every 15 minutes by the scheduler (routes/console.php) or manually.
     *
     * @return int number of cases escalated
     */
    public function escalateOverdue(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;

        Grievance::with('assignee')->awaitingResponse()->where('due_at', '<', $now)
            ->where('escalation_level', '<', self::MAX_ESCALATION_LEVEL)
            ->orderBy('due_at')->get()
            ->each(function (Grievance $grievance) use ($now, &$count) {
                DB::transaction(function () use ($grievance, $now) {
                    $level = $grievance->escalation_level + 1;
                    $target = $this->escalationTarget($level, $grievance->assigned_to);
                    $missed = $grievance->due_at->copy();
                    $previous = $grievance->assignee?->name ?? 'nobody (unassigned)';

                    $grievance->escalation_level = $level;
                    $grievance->escalated_at = $now;
                    $grievance->due_at = $now->copy()->addHours(self::ESCALATION_HOURS);
                    if ($target) {
                        $grievance->assigned_to = $target->id;
                        $grievance->assigned_at = $now;
                        if ($grievance->status === GrievanceStatus::Open) {
                            $grievance->status = GrievanceStatus::Assigned;
                        }
                    }
                    $grievance->save();

                    $this->log($grievance, null, 'escalated', sprintf(
                        'Automatic escalation to level %d: the response deadline of %s was missed (case was with %s). %s New deadline %s.',
                        $level, $missed->format('d M Y H:i'), $previous,
                        $target ? 'Now assigned to '.$target->name.' ('.$target->roleLabel().').' : 'No '.($level === 1 ? 'coordinator' : 'administrator').' available – flagged for management.',
                        $grievance->due_at->format('d M Y H:i')), $now);
                });
                $count++;
            });

        return $count;
    }

    /** Level 1 → the coordinator with the fewest open cases; level 2 → an administrator. */
    private function escalationTarget(int $level, ?int $currentAssignee): ?User
    {
        $role = $level === 1 ? Role::Coordinator : Role::Admin;

        return User::select('users.*')
            ->addSelect(['open_cases' => Grievance::selectRaw('COUNT(*)')->whereColumn('grievances.assigned_to', 'users.id')
                ->whereIn('status', GrievanceStatus::awaitingResponse())])
            ->where('role', $role->value)->where('is_active', true)
            ->orderByRaw('CASE WHEN users.id = ? THEN 1 ELSE 0 END', [$currentAssignee ?? 0])
            ->orderBy('open_cases')->orderBy('users.id')
            ->first();
    }

    private function assertNotClosed(Grievance $grievance): void
    {
        if ($grievance->isClosed()) {
            throw ValidationException::withMessages(['status' => 'This case is closed. Reopen it first.']);
        }
    }

    private function log(Grievance $grievance, ?User $actor, string $type, string $note, ?Carbon $at = null): void
    {
        GrievanceAction::create([
            'grievance_id' => $grievance->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'note' => $note,
            'created_at' => $at ?? now(),
        ]);
    }
}
