<?php

namespace App\Services;

use App\Enums\ReviewFlagStatus;
use App\Enums\ReviewFlagType;
use App\Models\Household;
use App\Models\ReviewFlag;
use App\Models\User;
use App\Support\MlService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Feature 4 – Duplicate and anomaly detection.
 *
 * Finds households that look like the same family registered twice (same phone,
 * near-identical head name, same shelter...) and registrations with implausible
 * data, and queues them for a reviewer. The scoring is a transparent sum of signals
 * (config/duplicates.php) so every flag can be explained; when an ML service is
 * configured (config/ml.php) the pair scoring is delegated to it and the local
 * rules are the fallback. A person always takes the final decision.
 */
class DuplicateDetectionService
{
    // ------------------------------------------------------------------
    // Profiles: the few fields a comparison needs
    // ------------------------------------------------------------------

    /** @return array<string,mixed> */
    public function profile(Household $household): array
    {
        return $this->profileFromInput([
            'id' => $household->id,
            'code' => $household->code,
            'head_name' => $household->head_name,
            'phone' => $household->phone,
            'block_id' => $household->block_id,
            'shelter_number' => $household->shelter_number,
            'head_age' => $household->head_age,
            'household_size' => $household->household_size,
            'block_code' => $household->relationLoaded('block') || $household->block_id ? $household->block?->code : null,
        ]);
    }

    /** @param array<string,mixed> $in */
    public function profileFromInput(array $in): array
    {
        $name = $this->normaliseName((string) ($in['head_name'] ?? ''));

        return [
            'id' => $in['id'] ?? null,
            'code' => $in['code'] ?? null,
            'head_name' => (string) ($in['head_name'] ?? ''),
            'name' => $name,
            'tokens' => $name === '' ? [] : explode(' ', $name),
            'phone' => $this->normalisePhone($in['phone'] ?? null),
            'block_id' => isset($in['block_id']) && $in['block_id'] !== '' ? (int) $in['block_id'] : null,
            'block_code' => $in['block_code'] ?? null,
            'shelter' => $this->normaliseShelter($in['shelter_number'] ?? null),
            'shelter_label' => trim((string) ($in['shelter_number'] ?? '')) ?: null,
            'age' => isset($in['head_age']) && $in['head_age'] !== '' ? (int) $in['head_age'] : null,
            'size' => isset($in['household_size']) && $in['household_size'] !== '' ? (int) $in['household_size'] : null,
        ];
    }

    public function normalisePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (strlen($digits) >= 13 && str_starts_with($digits, '880')) {
            $digits = substr($digits, 2); // +880 1XXXXXXXXX → 01XXXXXXXXX
        }

        return strlen($digits) >= 6 ? $digits : null;
    }

    public function normaliseName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $name) ?? '';
        $aliases = config('duplicates.name_aliases', []);
        $tokens = array_values(array_filter(preg_split('/\s+/u', $name) ?: [], fn ($t) => $t !== ''));
        $tokens = array_map(fn (string $t) => $aliases[$t] ?? $t, $tokens);

        return implode(' ', $tokens);
    }

    private function normaliseShelter(?string $shelter): ?string
    {
        $s = strtoupper(preg_replace('/[\s\-_\/]+/', '', (string) $shelter) ?? '');

        return $s === '' ? null : $s;
    }

    // ------------------------------------------------------------------
    // Pair scoring (pure function of two profiles)
    // ------------------------------------------------------------------

    /**
     * @return array{score: float, signals: array<int, array{signal: string, detail: string, points: float}>}
     */
    public function comparePair(array $a, array $b): array
    {
        $p = config('duplicates.points');
        $signals = [];

        if ($a['phone'] && $b['phone'] && $a['phone'] === $b['phone']) {
            $signals[] = ['signal' => 'Same phone number', 'detail' => $a['phone'], 'points' => (float) $p['phone']];
        }

        $similarity = $this->nameSimilarity($a, $b);
        $floor = (float) config('duplicates.name_floor');
        if ($similarity >= $floor && $a['name'] !== '' && $b['name'] !== '') {
            $points = round($p['name'] * ($similarity - $floor) / (1 - $floor), 1);
            $signals[] = ['signal' => $similarity >= 0.999 ? 'Same head of household name' : 'Similar head of household name',
                'detail' => sprintf('"%s" vs "%s" (%d%% similar)', $a['head_name'], $b['head_name'], round($similarity * 100)), 'points' => $points];
        }

        if ($a['shelter'] && $b['shelter'] && $a['shelter'] === $b['shelter'] && $a['block_id'] === $b['block_id']) {
            $signals[] = ['signal' => 'Same shelter number', 'detail' => $a['shelter_label'] ?? $a['shelter'], 'points' => (float) $p['shelter']];
        }
        if ($a['block_id'] && $a['block_id'] === $b['block_id']) {
            $signals[] = ['signal' => 'Same block', 'detail' => $a['block_code'] ?? $b['block_code'] ?? 'same block', 'points' => (float) $p['block']];
        }
        if ($a['age'] !== null && $b['age'] !== null && abs($a['age'] - $b['age']) <= (int) config('duplicates.age_tolerance')) {
            $signals[] = ['signal' => 'Head of household age matches', 'detail' => $a['age'].' vs '.$b['age'], 'points' => (float) $p['age']];
        }
        if ($a['size'] !== null && $a['size'] === $b['size']) {
            $signals[] = ['signal' => 'Same household size', 'detail' => (string) $a['size'], 'points' => (float) $p['size']];
        }

        $score = min(100, round(array_sum(array_column($signals, 'points')), 1));

        return ['score' => $score, 'signals' => $signals];
    }

    /** Jaro–Winkler similarity of the normalised names; identical token sets count as 1. */
    public function nameSimilarity(array $a, array $b): float
    {
        if ($a['name'] === '' || $b['name'] === '') {
            return 0.0;
        }
        if ($a['name'] === $b['name']) {
            return 1.0;
        }
        $ta = $a['tokens'];
        $tb = $b['tokens'];
        sort($ta);
        sort($tb);
        if ($ta === $tb) {
            return 1.0;
        }

        return max($this->jaroWinkler($a['name'], $b['name']), $this->jaroWinkler(implode(' ', $ta), implode(' ', $tb)));
    }

    public function jaroWinkler(string $s1, string $s2): float
    {
        $a = preg_split('//u', $s1, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $b = preg_split('//u', $s2, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $la = count($a);
        $lb = count($b);
        if ($la === 0 || $lb === 0) {
            return 0.0;
        }
        $range = max(0, intdiv(max($la, $lb), 2) - 1);
        $ma = array_fill(0, $la, false);
        $mb = array_fill(0, $lb, false);
        $matches = 0;
        for ($i = 0; $i < $la; $i++) {
            for ($j = max(0, $i - $range); $j < min($lb, $i + $range + 1); $j++) {
                if (! $mb[$j] && $a[$i] === $b[$j]) {
                    $ma[$i] = $mb[$j] = true;
                    $matches++;
                    break;
                }
            }
        }
        if ($matches === 0) {
            return 0.0;
        }
        $t = 0;
        $k = 0;
        for ($i = 0; $i < $la; $i++) {
            if (! $ma[$i]) {
                continue;
            }
            while (! $mb[$k]) {
                $k++;
            }
            if ($a[$i] !== $b[$k]) {
                $t++;
            }
            $k++;
        }
        $jaro = ($matches / $la + $matches / $lb + ($matches - $t / 2) / $matches) / 3;
        $prefix = 0;
        for ($i = 0; $i < min(4, $la, $lb); $i++) {
            if ($a[$i] !== $b[$i]) {
                break;
            }
            $prefix++;
        }

        return round($jaro + $prefix * 0.1 * (1 - $jaro), 4);
    }

    /**
     * Score many pairs at once: through the ML service when one is configured, else locally.
     *
     * @param  array<int, array{0: array, 1: array}>  $pairs
     * @return array<int, array{score: float, signals: array, method: string}> method: ml-service | rules
     */
    public function scorePairs(array $pairs): array
    {
        $url = MlService::url();
        if ($url && $pairs !== []) {
            try {
                $response = Http::timeout((int) config('ml.timeout', 5))
                    ->post(rtrim($url, '/').'/duplicates', ['pairs' => array_map(fn ($p) => ['a' => $this->publicProfile($p[0]), 'b' => $this->publicProfile($p[1])], $pairs)])
                    ->throw()->json('results');
                if (is_array($response) && count($response) === count($pairs)) {
                    return array_map(fn ($r) => ['score' => min(100, round((float) ($r['score'] ?? 0), 1)), 'signals' => $r['signals'] ?? [], 'method' => 'ml-service'], $response);
                }
            } catch (\Throwable $e) {
                MlService::failed($e);
                Log::warning('Duplicate detection: ML service unavailable, using local rules.', ['error' => $e->getMessage()]);
            }
        }

        return array_map(fn ($p) => $this->comparePair($p[0], $p[1]) + ['method' => 'rules'], $pairs);
    }

    private function publicProfile(array $p): array
    {
        return ['id' => $p['id'], 'code' => $p['code'], 'head_name' => $p['head_name'], 'phone' => $p['phone'], 'block_id' => $p['block_id'],
            'shelter' => $p['shelter'], 'age' => $p['age'], 'size' => $p['size'],
            // only used to word the evidence the way the local rules do
            'shelter_label' => $p['shelter_label'] ?? null, 'block_code' => $p['block_code'] ?? null];
    }

    // ------------------------------------------------------------------
    // Finding candidates
    // ------------------------------------------------------------------

    /**
     * Candidate partners for one profile: households sharing the phone, the block or a
     * name token (blocking keeps the comparison far below n²).
     *
     * @param  Collection<int, array>  $profiles  keyed by household id
     * @return int[]
     */
    private function candidateIds(array $profile, Collection $profiles, array $index): array
    {
        $ids = [];
        if ($profile['phone']) {
            $ids = array_merge($ids, $index['phone'][$profile['phone']] ?? []);
        }
        if ($profile['block_id']) {
            $ids = array_merge($ids, $index['block'][$profile['block_id']] ?? []);
        }
        foreach ($profile['tokens'] as $token) {
            if (mb_strlen($token) >= 3) {
                $ids = array_merge($ids, $index['token'][$token] ?? []);
            }
        }

        return array_values(array_unique(array_filter($ids, fn ($id) => $id !== $profile['id'])));
    }

    private function buildIndex(Collection $profiles): array
    {
        $index = ['phone' => [], 'block' => [], 'token' => []];
        foreach ($profiles as $p) {
            if ($p['phone']) {
                $index['phone'][$p['phone']][] = $p['id'];
            }
            if ($p['block_id']) {
                $index['block'][$p['block_id']][] = $p['id'];
            }
            foreach ($p['tokens'] as $token) {
                if (mb_strlen($token) >= 3) {
                    $index['token'][$token][] = $p['id'];
                }
            }
        }

        return $index;
    }

    /**
     * Live check: the active households that look like the given registration data
     * (used before a household is registered and on the household page).
     *
     * @param  array<string,mixed>  $input
     * @return Collection<int, array{household: Household, score: float, signals: array}>
     */
    public function matchesFor(array $input, ?int $excludeId = null, int $limit = 5): Collection
    {
        $profile = $this->profileFromInput($input + ['id' => $excludeId ?? -1]);
        $households = Household::active()->with('block')->when($excludeId, fn ($q) => $q->whereKeyNot($excludeId))->get();
        $profiles = $households->mapWithKeys(fn (Household $h) => [$h->id => $this->profile($h)]);
        $ids = $this->candidateIds($profile, $profiles, $this->buildIndex($profiles));
        $pairs = array_map(fn ($id) => [$profile, $profiles[$id]], $ids);
        $results = $this->scorePairs($pairs);

        $threshold = (float) config('duplicates.threshold');
        $matches = collect();
        foreach ($ids as $i => $id) {
            if ($results[$i]['score'] >= $threshold) {
                $matches->push(['household' => $households->firstWhere('id', $id), 'score' => $results[$i]['score'], 'signals' => $results[$i]['signals'], 'method' => $results[$i]['method']]);
            }
        }

        return $matches->sortByDesc('score')->take($limit)->values();
    }

    // ------------------------------------------------------------------
    // Scan: raise, refresh and clear flags
    // ------------------------------------------------------------------

    /**
     * @return array{duplicates: int, anomalies: int, new: int, cleared: int, compared: int}
     */
    public function scan(?User $actor = null, ?Carbon $now = null): array
    {
        $now ??= now();
        $households = Household::active()->with('block')->get();
        $profiles = $households->mapWithKeys(fn (Household $h) => [$h->id => $this->profile($h)]);
        $index = $this->buildIndex($profiles);

        // Collect every candidate pair once (low id first).
        $pairs = [];
        foreach ($profiles as $id => $profile) {
            foreach ($this->candidateIds($profile, $profiles, $index) as $other) {
                if ($other > $id) {
                    $pairs[$id.':'.$other] = [$profile, $profiles[$other]];
                }
            }
        }
        $pairs = array_values($pairs);
        $results = $this->scorePairs($pairs);
        $threshold = (float) config('duplicates.threshold');

        $found = [];
        $stats = ['duplicates' => 0, 'anomalies' => 0, 'new' => 0, 'cleared' => 0, 'compared' => count($pairs)];

        DB::transaction(function () use ($pairs, $results, $threshold, $now, &$found, &$stats, $profiles) {
            foreach ($pairs as $i => [$a, $b]) {
                if ($results[$i]['score'] < $threshold) {
                    continue;
                }
                $fingerprint = ReviewFlag::duplicateFingerprint($a['id'], $b['id']);
                $found[] = $fingerprint;
                $stats['duplicates']++;
                $stats['new'] += $this->upsert($fingerprint, [
                    'type' => ReviewFlagType::Duplicate, 'household_id' => min($a['id'], $b['id']), 'related_household_id' => max($a['id'], $b['id']),
                    // for a duplicate, `rule` records what produced the score: the ML service's model or (null) the local point rules
                    'rule' => $results[$i]['method'] === 'ml-service' ? 'ml-service' : null, 'score' => $results[$i]['score'], 'signals' => $results[$i]['signals'],
                ], $now);
            }

            foreach ($this->anomalies($profiles) as $anomaly) {
                $fingerprint = ReviewFlag::anomalyFingerprint($anomaly['household_id'], $anomaly['rule']);
                $found[] = $fingerprint;
                $stats['anomalies']++;
                $stats['new'] += $this->upsert($fingerprint, [
                    'type' => ReviewFlagType::Anomaly, 'household_id' => $anomaly['household_id'], 'related_household_id' => null,
                    'rule' => $anomaly['rule'], 'score' => 0, 'signals' => [['signal' => $anomaly['signal'], 'detail' => $anomaly['detail'], 'points' => 0]],
                ], $now);
            }

            // Pending flags that no longer match (data corrected, household deactivated) are cleared.
            $stats['cleared'] = ReviewFlag::pending()->whereNotIn('fingerprint', $found)
                ->update(['status' => ReviewFlagStatus::Cleared->value, 'resolution' => 'No longer matched on rescan', 'reviewed_at' => $now, 'updated_at' => $now]);
        });

        return $stats;
    }

    /** Create or refresh a flag; returns 1 when it is new. */
    private function upsert(string $fingerprint, array $attributes, Carbon $now): int
    {
        $flag = ReviewFlag::where('fingerprint', $fingerprint)->first();
        if (! $flag) {
            ReviewFlag::create($attributes + ['fingerprint' => $fingerprint, 'status' => ReviewFlagStatus::Pending, 'detected_at' => $now, 'last_seen_at' => $now]);

            return 1;
        }
        $flag->fill(['score' => $attributes['score'], 'signals' => $attributes['signals'], 'rule' => $attributes['rule'], 'last_seen_at' => $now]);
        if ($flag->status === ReviewFlagStatus::Cleared) {
            $flag->status = ReviewFlagStatus::Pending; // it is back
            $flag->resolution = null;
            $flag->reviewed_at = null;
        }
        $flag->save();

        return 0;
    }

    /**
     * Single-registration anomalies.
     *
     * @param  Collection<int, array>  $profiles
     * @return array<int, array{household_id: int, rule: string, signal: string, detail: string}>
     */
    public function anomalies(Collection $profiles): array
    {
        $c = config('duplicates.anomaly');
        $out = [];
        $phones = $profiles->filter(fn ($p) => $p['phone'])->countBy('phone');
        $shelters = $profiles->filter(fn ($p) => $p['shelter'] && $p['block_id'])->countBy(fn ($p) => $p['block_id'].'/'.$p['shelter']);

        foreach ($profiles as $p) {
            if ($p['size'] !== null && $p['size'] >= $c['max_household_size']) {
                $out[] = ['household_id' => $p['id'], 'rule' => 'size', 'signal' => 'Household size unusually large', 'detail' => $p['size'].' members (limit '.$c['max_household_size'].')'];
            }
            if ($p['age'] !== null && ($p['age'] < $c['min_head_age'] || $p['age'] > $c['max_head_age'])) {
                $out[] = ['household_id' => $p['id'], 'rule' => 'age', 'signal' => 'Head of household age implausible', 'detail' => $p['age'].' years'];
            }
            if ($p['phone'] && ($phones[$p['phone']] ?? 0) >= $c['shared_phone_households']) {
                $out[] = ['household_id' => $p['id'], 'rule' => 'shared_phone', 'signal' => 'Phone number shared by several households', 'detail' => $p['phone'].' is used by '.$phones[$p['phone']].' active households'];
            }
            $key = $p['block_id'].'/'.$p['shelter'];
            if ($p['shelter'] && ($shelters[$key] ?? 0) >= $c['shared_shelter_households']) {
                $out[] = ['household_id' => $p['id'], 'rule' => 'shared_shelter', 'signal' => 'Shelter number shared by several households', 'detail' => $p['shelter'].' has '.$shelters[$key].' active households'];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Review decisions
    // ------------------------------------------------------------------

    /** A reviewer confirms the duplicate: the household they do not keep is deactivated. */
    public function confirmDuplicate(ReviewFlag $flag, Household $keep, User $reviewer, ?string $note = null): ReviewFlag
    {
        $this->assertPending($flag);
        if (! $flag->isDuplicate() || ! in_array($keep->id, [$flag->household_id, $flag->related_household_id], true)) {
            throw ValidationException::withMessages(['keep' => 'Choose one of the two households in this flag.']);
        }
        $remove = $keep->id === $flag->household_id ? $flag->relatedHousehold : $flag->household;

        return DB::transaction(function () use ($flag, $keep, $remove, $reviewer, $note) {
            if ($remove->isActive()) {
                app(HouseholdService::class)->deactivate($remove, "Duplicate of {$keep->code} (review flag #{$flag->id})".($note ? ': '.$note : ''), $reviewer);
            }
            $flag->fill(['status' => ReviewFlagStatus::Confirmed, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note,
                'resolution' => "{$remove->code} deactivated, {$keep->code} kept"])->save();

            // Other pending flags of the removed household are moot now.
            ReviewFlag::pending()->involving($remove)->whereKeyNot($flag->id)
                ->update(['status' => ReviewFlagStatus::Cleared->value, 'resolution' => "{$remove->code} deactivated as a duplicate", 'reviewed_at' => now()]);

            return $flag;
        });
    }

    public function dismiss(ReviewFlag $flag, User $reviewer, string $note): ReviewFlag
    {
        $this->assertPending($flag);
        $flag->fill(['status' => ReviewFlagStatus::Dismissed, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note,
            'resolution' => $flag->isDuplicate() ? 'Different households' : 'Data verified as correct'])->save();

        return $flag;
    }

    /** An anomaly is confirmed once the record has been checked / corrected. */
    public function resolveAnomaly(ReviewFlag $flag, User $reviewer, string $note): ReviewFlag
    {
        $this->assertPending($flag);
        if ($flag->isDuplicate()) {
            throw ValidationException::withMessages(['flag' => 'Use the duplicate decision for this flag.']);
        }
        $flag->fill(['status' => ReviewFlagStatus::Confirmed, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note,
            'resolution' => 'Record checked and corrected'])->save();

        return $flag;
    }

    private function assertPending(ReviewFlag $flag): void
    {
        if (! $flag->isPending()) {
            throw ValidationException::withMessages(['status' => 'This flag has already been reviewed.']);
        }
    }
}
