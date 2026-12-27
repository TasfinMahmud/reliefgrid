<?php

namespace App\Services;

use App\Enums\AccessFlagStatus;
use App\Models\DataAccessFlag;
use App\Models\DataAccessLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feature 19 – Data-access review.
 *
 * Every page that shows one person's or household's record is written to an access log (who, which
 * record by code, when). A daily review turns unusual patterns into flags: bulk browsing, off-hours
 * access, a high volume of sensitive records, exports. Managers justify, escalate or dismiss them.
 * Everyone can see their own trail. Names of households are never stored in the log.
 */
class AccessReviewService
{
    // ------------------------------------------------------------------
    // Logging
    // ------------------------------------------------------------------

    /** Write a log row for a handled request when its route is one of the logged ones. */
    public function logRequest(Request $request, Response $response): ?DataAccessLog
    {
        $route = $request->route();
        $name = $route?->getName();
        $config = $name ? (config('access.logged_routes')[$name] ?? null) : null;
        $user = $request->user();
        if (! $config || ! $user || $response->getStatusCode() >= 400) {
            return null;
        }
        if ($request->hasSession() && $request->session()->has('errors')) {
            return null;   // a form that was sent back with validation errors did not show or change the record
        }

        [$type, $id, $label] = $this->subject($request);

        return DataAccessLog::create([
            'user_id' => $user->id,
            'route' => $name,
            'action' => $config['label'],
            'subject_type' => $type,
            'subject_id' => $id,
            'subject_label' => $label,
            'sensitive' => (bool) ($config['sensitive'] ?? false),
            'export' => (bool) ($config['export'] ?? false),
            'ip' => $request->ip(),
            'accessed_at' => now(),
        ]);
    }

    /** The first model bound to the route (base class name, id, code) – or the looked-up card uid. */
    private function subject(Request $request): array
    {
        foreach ($request->route()->parameters() as $parameter) {
            if ($parameter instanceof Model) {
                $label = $parameter->getAttribute('code') ?? $parameter->getAttribute('token_uid');

                return [class_basename($parameter), $parameter->getKey(), $label ? mb_substr((string) $label, 0, 40) : null];
            }
        }
        if ($request->filled('token_uid')) {
            return ['Token', null, mb_substr((string) $request->input('token_uid'), 0, 40)];
        }

        return [null, null, null];
    }

    // ------------------------------------------------------------------
    // Review
    // ------------------------------------------------------------------

    /**
     * Run the rules over the window and create the flags that are missing. Existing flags keep their
     * status; their record count and details are refreshed. Returns the number of new flags.
     */
    public function review(?Carbon $from = null, ?Carbon $to = null): int
    {
        $to ??= now();
        $from ??= $to->copy()->subDays((int) config('access.review_window_days'))->startOfDay();
        $logs = DataAccessLog::query()->between($from, $to)->orderBy('accessed_at')->get();
        $rules = config('access.rules');
        $created = 0;

        // Bulk browsing: distinct household records per user per clock hour.
        $created += $this->flagGroups($logs->where('subject_type', 'Household')->where('export', false), 'bulk',
            fn (DataAccessLog $l) => $l->accessed_at->copy()->startOfHour(), fn (Carbon $start) => $start->copy()->endOfHour(),
            fn (Collection $group) => $group->pluck('subject_id')->unique()->count() > (int) $rules['bulk']['threshold']);

        // Off-hours: anything between from:00 and to:00, one flag per user per night.
        $nightFrom = (int) $rules['off_hours']['from'];
        $nightTo = (int) $rules['off_hours']['to'];
        $created += $this->flagGroups($logs->filter(fn (DataAccessLog $l) => $l->accessed_at->hour >= $nightFrom || $l->accessed_at->hour < $nightTo), 'off_hours',
            fn (DataAccessLog $l) => ($l->accessed_at->hour < $nightTo ? $l->accessed_at->copy()->subDay() : $l->accessed_at->copy())->setTime($nightFrom, 0),
            fn (Carbon $start) => $start->copy()->addDay()->setTime($nightTo, 0)->subSecond(),
            fn (Collection $group) => $group->isNotEmpty());

        // Sensitive volume: distinct grievance / complaint / referral records per user per day.
        $created += $this->flagGroups($logs->where('sensitive', true)->where('export', false), 'sensitive_volume',
            fn (DataAccessLog $l) => $l->accessed_at->copy()->startOfDay(), fn (Carbon $start) => $start->copy()->endOfDay(),
            fn (Collection $group) => $group->map(fn ($l) => $l->subject_type.'#'.$l->subject_id)->unique()->count() > (int) $rules['sensitive_volume']['threshold']);

        // Exports of the log itself.
        $created += $this->flagGroups($logs->where('export', true), 'export',
            fn (DataAccessLog $l) => $l->accessed_at->copy()->startOfDay(), fn (Carbon $start) => $start->copy()->endOfDay(),
            fn (Collection $group) => $group->count() >= (int) $rules['export']['threshold']);

        return $created;
    }

    /** Group the rows by user and window, test each group, upsert one flag per matching group. */
    private function flagGroups(Collection $logs, string $rule, callable $windowStart, callable $windowEnd, callable $matches): int
    {
        $created = 0;
        $groups = $logs->groupBy(fn (DataAccessLog $l) => $l->user_id.'|'.$windowStart($l)->format('Y-m-d H:i:s'));
        foreach ($groups as $key => $group) {
            if (! $matches($group)) {
                continue;
            }
            [$userId, $start] = explode('|', $key, 2);
            $start = Carbon::parse($start);
            $records = $group->map(fn ($l) => ($l->subject_type ?? $l->route).'#'.($l->subject_id ?? $l->subject_label))->unique()->count();
            $details = [
                'sample' => $group->map(fn ($l) => $l->subject())->unique()->take(12)->values()->all(),
                'routes' => $group->groupBy('action')->map->count()->all(),
                'first' => $group->min('accessed_at')?->toDateTimeString(),
                'last' => $group->max('accessed_at')?->toDateTimeString(),
            ];
            $flag = DataAccessFlag::firstOrNew(['user_id' => (int) $userId, 'rule' => $rule, 'window_start' => $start]);
            if (! $flag->exists) {
                $flag->fill(['code' => DataAccessFlag::nextCode(), 'window_end' => $windowEnd($start), 'status' => AccessFlagStatus::Open, 'detected_at' => now()]);
                $created++;
            }
            $flag->fill(['records' => $records, 'details' => $details])->save();
        }

        return $created;
    }

    // ------------------------------------------------------------------
    // Decisions and housekeeping
    // ------------------------------------------------------------------

    public function decide(DataAccessFlag $flag, AccessFlagStatus $status, ?string $note, User $reviewer): DataAccessFlag
    {
        $flag->update(['status' => $status, 'review_note' => $note, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);

        return $flag;
    }

    /** Delete log rows older than the retention period (flags are kept). */
    public function prune(): int
    {
        return DataAccessLog::where('accessed_at', '<', now()->subDays((int) config('access.retention_days')))->delete();
    }

    // ------------------------------------------------------------------
    // Reading
    // ------------------------------------------------------------------

    /** @return array<string,int> */
    public function summary(): array
    {
        $today = DataAccessLog::query()->between(now()->startOfDay(), now()->endOfDay());

        return [
            'today' => (clone $today)->count(),
            'users_today' => (clone $today)->distinct()->count('user_id'),
            'sensitive_today' => (clone $today)->sensitive()->count(),
            'open_flags' => DataAccessFlag::open()->count(),
            'week' => DataAccessLog::query()->between(now()->subDays(6)->startOfDay(), now()->endOfDay())->count(),
        ];
    }

    /** Accesses per user over a period, most first. */
    public function byUser(Carbon $from, Carbon $to): Collection
    {
        $rows = DataAccessLog::query()->between($from, $to)->get()->groupBy('user_id');
        $users = User::whereIn('id', $rows->keys())->get()->keyBy('id');

        return $rows->map(fn (Collection $logs, $userId) => [
            'user' => $users->get($userId),
            'total' => $logs->count(),
            'records' => $logs->map(fn ($l) => $l->subject_type.'#'.$l->subject_id)->unique()->count(),
            'sensitive' => $logs->where('sensitive', true)->count(),
            'off_hours' => $logs->filter(fn ($l) => $l->accessed_at->hour >= (int) config('access.rules.off_hours.from') || $l->accessed_at->hour < (int) config('access.rules.off_hours.to'))->count(),
            'last' => $logs->max('accessed_at'),
            'flags' => DataAccessFlag::where('user_id', $userId)->open()->count(),
        ])->sortByDesc('total')->values();
    }

    /** Who looked at one record, most recent first. */
    public function historyOf(string $subjectType, int $subjectId): Collection
    {
        return DataAccessLog::with('user')->where('subject_type', $subjectType)->where('subject_id', $subjectId)->orderByDesc('accessed_at')->limit(50)->get();
    }
}
