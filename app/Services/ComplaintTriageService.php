<?php

namespace App\Services;

use App\Enums\IntakeStatus;
use App\Models\Block;
use App\Models\ComplaintIntake;
use App\Models\User;
use App\Support\MlService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Feature 10 – Complaint triage.
 *
 * Raw complaints in Bangla or English (SMS, hotline notes, help-desk slips) are
 * analysed with a transparent keyword model (config/triage.php): language, the most
 * likely category, an urgency, whether the case is sensitive, the block mentioned and
 * whether it repeats a recent complaint. A reviewer confirms or corrects the suggestion
 * and opens a Feature 11 grievance with one click; corrections are kept so the model's
 * accuracy can be measured. When an ML service is configured (config/ml.php) the
 * analysis is delegated to its /triage endpoint with the keyword model as fallback.
 */
class ComplaintTriageService
{
    // ------------------------------------------------------------------
    // Analysis (pure function of the text)
    // ------------------------------------------------------------------

    /**
     * @return array{language: string, category: ?string, urgency: string, sensitive: bool, confidence: int, scores: array<string,int>, keywords: array<string,string[]>, urgency_hits: string[], method: string}
     */
    public function analyse(string $text): array
    {
        $language = $this->detectLanguage($text);
        $haystack = $this->normalise($text);
        $scores = [];
        $keywords = [];
        foreach (config('triage.categories') as $category => $def) {
            $scores[$category] = 0;
            $keywords[$category] = [];
            foreach (array_unique(array_map('mb_strtolower', $def['keywords'])) as $keyword) {
                if ($this->contains($haystack, $keyword)) {
                    $scores[$category]++;
                    $keywords[$category][] = $keyword;
                }
            }
        }
        $total = array_sum($scores);
        arsort($scores);
        $best = array_key_first($scores);
        $category = $total > 0 ? $best : null;
        $confidence = $total > 0 ? (int) round($scores[$best] / $total * 100) : 0;

        $urgencyHits = [];
        $urgency = $category ? (config("triage.categories.{$category}.default_urgency") ?? 'normal') : 'normal';
        foreach (['critical', 'high'] as $level) {
            foreach (array_unique(array_map('mb_strtolower', config("triage.urgency_keywords.{$level}"))) as $keyword) {
                if ($this->contains($haystack, $keyword)) {
                    $urgencyHits[] = $keyword;
                    $urgency = $this->higherUrgency($urgency, $level);
                }
            }
        }

        return [
            'language' => $language,
            'category' => $category,
            'urgency' => $urgency,
            'sensitive' => $category !== null && in_array($category, config('triage.sensitive'), true),
            'confidence' => $confidence,
            'scores' => $scores,
            'keywords' => array_filter($keywords),
            'urgency_hits' => array_values(array_unique($urgencyHits)),
            'method' => 'keywords',
        ];
    }

    /**
     * bn / en / mixed / unknown from the share of Bengali vs Latin letters; a text in Latin letters
     * is bn-latn (Bangla typed in Latin letters) when Bangla words outnumber English function words.
     */
    public function detectLanguage(string $text): string
    {
        $bengali = preg_match_all('/(?![\x{09E6}-\x{09EF}])[\x{0980}-\x{09FF}]/u', $text); // Bengali letters, not digits
        $latin = preg_match_all('/[A-Za-z]/', $text);
        $letters = $bengali + $latin;
        if ($letters === 0) {
            return 'unknown';
        }
        if ($bengali / $letters >= 0.6) {
            return 'bn';
        }
        if ($latin / $letters < 0.6) {
            return 'mixed';
        }
        preg_match_all("/[a-z']+/", strtolower($text), $m);
        $bangla = array_flip(config('triage.language_words.bn-latn', []));
        $english = array_flip(config('triage.language_words.en', []));
        $ending = '/('.implode('|', array_map('preg_quote', config('triage.language_suffixes', []))).')$/';
        $romanised = $plain = 0;
        foreach ($m[0] as $word) {
            $romanised += (int) (isset($bangla[$word]) || (config('triage.language_suffixes') && preg_match($ending, $word)));
            $plain += (int) isset($english[$word]);
        }

        return $romanised > $plain ? 'bn-latn' : 'en';
    }

    /** The block a complaint talks about: a code like B-03 or a block name. */
    public function detectBlock(string $text): ?Block
    {
        if (preg_match('/\bB-?0?(\d{1,2})\b/i', $text, $m)) {
            $block = Block::where('code', sprintf('B-%02d', (int) $m[1]))->first();
            if ($block) {
                return $block;
            }
        }
        $lower = mb_strtolower($text);
        foreach (Block::orderBy('code')->get() as $block) {
            if ($block->name && mb_strlen($block->name) >= 4 && str_contains($lower, mb_strtolower($block->name))) {
                return $block;
            }
        }

        return null;
    }

    private function normalise(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{M}\p{N}\s\']+/u', ' ', $text) ?? ''; // \p{M}: Bangla vowel signs are combining marks

        return ' '.preg_replace('/\s+/u', ' ', trim($text)).' ';
    }

    /** English/romanised keywords match whole words; Bangla keywords match at the start of a word (suffixes allowed). */
    private function contains(string $haystack, string $keyword): bool
    {
        $keyword = mb_strtolower($keyword);
        if (preg_match('/[\x{0980}-\x{09FF}]/u', $keyword)) {
            return (bool) preg_match('/(?<![\p{L}\p{M}])'.preg_quote($keyword, '/').'/u', $haystack);
        }

        return (bool) preg_match('/(?<![\p{L}\p{M}\p{N}])'.preg_quote($keyword, '/').'(?![\p{L}\p{M}\p{N}])/u', $haystack);
    }

    private function higherUrgency(string $a, string $b): string
    {
        $rank = ['low' => 0, 'normal' => 1, 'high' => 2, 'critical' => 3];

        return ($rank[$b] ?? 0) > ($rank[$a] ?? 0) ? $b : $a;
    }

    /**
     * Analyse many texts: through the ML service when configured, else locally.
     *
     * @param  array<string,string>  $texts  key => text
     * @return array<string, array>
     */
    public function analyseMany(array $texts): array
    {
        $url = MlService::url();
        if ($url && $texts !== []) {
            try {
                $response = Http::timeout((int) config('ml.timeout', 5))
                    ->post(rtrim($url, '/').'/triage', ['texts' => array_map(fn ($k, $t) => ['key' => $k, 'text' => $t], array_keys($texts), $texts)])
                    ->throw()->json('results');
                if (is_array($response)) {
                    $out = [];
                    foreach ($response as $r) {
                        $category = $r['category'] ?? null;
                        $out[$r['key']] = [
                            'language' => $r['language'] ?? $this->detectLanguage($texts[$r['key']] ?? ''),
                            'category' => $category && config("triage.categories.{$category}") ? $category : null,
                            'urgency' => in_array($r['urgency'] ?? '', array_keys(ComplaintIntake::URGENCIES), true) ? $r['urgency'] : 'normal',
                            // restricted when the category is a sensitive one, or when the model says the text probably is (it errs on the safe side)
                            'sensitive' => $category !== null && config("triage.categories.{$category}") && (in_array($category, config('triage.sensitive'), true) || ! empty($r['sensitive'])),
                            'confidence' => (int) min(100, max(0, round((float) ($r['confidence'] ?? 0) * (($r['confidence'] ?? 0) <= 1 ? 100 : 1)))),
                            'scores' => $r['scores'] ?? [],
                            'keywords' => $r['keywords'] ?? [],
                            'urgency_hits' => $r['urgency_hits'] ?? [],
                            'method' => 'ml-service',
                        ];
                    }
                    if (count($out) === count($texts)) {
                        return $out;
                    }
                }
            } catch (\Throwable $e) {
                MlService::failed($e);
                Log::warning('Complaint triage: ML service unavailable, using the keyword model.', ['error' => $e->getMessage()]);
            }
        }

        return array_map(fn ($t) => $this->analyse($t), $texts);
    }

    // ------------------------------------------------------------------
    // Intake
    // ------------------------------------------------------------------

    /** @param array<string,mixed> $data */
    public function receive(array $data, User $actor): ComplaintIntake
    {
        return $this->receiveMany([$data], $actor)->first();
    }

    /**
     * @param  array<int, array<string,mixed>>  $items  each with channel, raw_text, optional sender / received_at
     * @return Collection<int, ComplaintIntake>
     */
    public function receiveMany(array $items, User $actor): Collection
    {
        $analyses = $this->analyseMany(array_map(fn ($i) => (string) $i['raw_text'], $items));

        return DB::transaction(function () use ($items, $analyses, $actor) {
            $created = collect();
            foreach ($items as $i => $data) {
                $a = $analyses[$i];
                $text = trim((string) $data['raw_text']);
                $receivedAt = isset($data['received_at']) ? Carbon::parse($data['received_at']) : now();
                $intake = ComplaintIntake::create([
                    'code' => ComplaintIntake::nextCode(),
                    'channel' => $data['channel'],
                    'sender' => $data['sender'] ?? null,
                    'raw_text' => $text,
                    'received_at' => $receivedAt,
                    'logged_by' => $actor->id,
                    'language' => $a['language'],
                    'suggested_category' => $a['category'],
                    'suggested_urgency' => $a['urgency'],
                    'sensitive' => $a['sensitive'],
                    'suggested_block_id' => $this->detectBlock($text)?->id,
                    'confidence' => $a['confidence'],
                    'analysis' => ['scores' => $a['scores'], 'keywords' => $a['keywords'], 'urgency_hits' => $a['urgency_hits'], 'method' => $a['method']],
                    'status' => IntakeStatus::New,
                ]);
                $repeat = $this->findRepeat($intake);
                if ($repeat) {
                    $intake->update(['repeat_of_id' => $repeat->id]);
                }
                $created->push($intake);
            }

            return $created;
        });
    }

    /** Split a pasted batch (one complaint per line) into intake items. */
    public function parseBatch(string $text, string $channel): array
    {
        $items = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $sender = null;
            if (preg_match('/^(\+?\d[\d\s\-]{5,20})\s*[:|\-–]\s*(.+)$/u', $line, $m)) { // "01711000000: text"
                $sender = preg_replace('/\s+/', '', $m[1]);
                $line = trim($m[2]);
            }
            if (mb_strlen($line) >= 5) {
                $items[] = ['channel' => $channel, 'sender' => $sender, 'raw_text' => $line];
            }
        }

        return $items;
    }

    /** An earlier open or converted complaint with very similar wording, or the same sender on the same topic. */
    public function findRepeat(ComplaintIntake $intake): ?ComplaintIntake
    {
        $since = $intake->received_at->copy()->subDays((int) config('triage.repeat_window_days'));
        $candidates = ComplaintIntake::whereKeyNot($intake->id)->where('received_at', '>=', $since)->where('received_at', '<=', $intake->received_at)
            ->whereNull('repeat_of_id')->where('status', '!=', IntakeStatus::Dismissed->value)->orderByDesc('received_at')->get();
        $tokens = $this->tokens($intake->raw_text);
        $threshold = (float) config('triage.repeat_similarity');
        foreach ($candidates as $candidate) {
            if ($intake->sender && $candidate->sender === $intake->sender && $candidate->suggested_category === $intake->suggested_category) {
                return $candidate;
            }
            $other = $this->tokens($candidate->raw_text);
            $union = count(array_unique(array_merge($tokens, $other)));
            if ($union > 0 && count(array_intersect($tokens, $other)) / $union >= $threshold) {
                return $candidate;
            }
        }

        return null;
    }

    /** @return string[] */
    private function tokens(string $text): array
    {
        $words = preg_split('/\s+/u', trim($this->normalise($text))) ?: [];

        return array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) >= 3)));
    }

    // ------------------------------------------------------------------
    // Decisions
    // ------------------------------------------------------------------

    public function review(ComplaintIntake $intake, string $category, string $urgency, User $actor, ?string $note = null): ComplaintIntake
    {
        $this->assertOpen($intake);
        $this->assertCategory($category, $urgency);
        $intake->fill([
            'status' => IntakeStatus::Reviewed, 'final_category' => $category, 'final_urgency' => $urgency,
            'sensitive' => in_array($category, config('triage.sensitive'), true),
            'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'decision_note' => $note,
        ])->save();

        return $intake;
    }

    /** Open a Feature 11 grievance from the complaint with the confirmed category and urgency. */
    public function convert(ComplaintIntake $intake, string $category, string $urgency, User $actor, array $extra = []): ComplaintIntake
    {
        $this->assertOpen($intake);
        $this->assertCategory($category, $urgency);
        if (! class_exists(GrievanceService::class)) {
            throw ValidationException::withMessages(['status' => 'Grievance management (Feature 11) is not installed.']);
        }

        return DB::transaction(function () use ($intake, $category, $urgency, $actor, $extra) {
            $grievance = app(GrievanceService::class)->receive([
                'channel' => $intake->channel,
                'language' => match ($intake->language) {
                    'bn', 'bn-latn', 'mixed' => 'bn', 'en' => 'en', default => 'other'
                },
                'category' => $category,
                'urgency' => $urgency,
                'subject' => $extra['subject'] ?? $intake->subject(),
                'description' => $intake->raw_text,
                'household_id' => $extra['household_id'] ?? null,
                'block_id' => $extra['block_id'] ?? $intake->suggested_block_id,
                'anonymous' => empty($intake->sender) && empty($extra['complainant_name']),
                'complainant_name' => $extra['complainant_name'] ?? null,
                'complainant_contact' => $intake->sender,
                'received_at' => $intake->received_at,
                'assigned_to' => $extra['assigned_to'] ?? null,
            ], $actor);

            $intake->fill([
                'status' => IntakeStatus::Converted, 'final_category' => $category, 'final_urgency' => $urgency,
                'sensitive' => in_array($category, config('triage.sensitive'), true),
                'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'grievance_id' => $grievance->id, 'decision_note' => $extra['note'] ?? null,
            ])->save();

            return $intake;
        });
    }

    public function dismiss(ComplaintIntake $intake, string $reason, User $actor): ComplaintIntake
    {
        $this->assertOpen($intake);
        $intake->fill(['status' => IntakeStatus::Dismissed, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'decision_note' => $reason])->save();

        return $intake;
    }

    /**
     * How often the suggestion matched the reviewer's decision.
     *
     * @return array{reviewed: int, category_agreement: ?int, urgency_agreement: ?int}
     */
    public function accuracy(): array
    {
        $decided = ComplaintIntake::whereNotNull('final_category')->get(['suggested_category', 'final_category', 'suggested_urgency', 'final_urgency']);
        $n = $decided->count();

        return [
            'reviewed' => $n,
            'category_agreement' => $n ? (int) round($decided->filter(fn ($i) => $i->suggested_category === $i->final_category)->count() / $n * 100) : null,
            'urgency_agreement' => $n ? (int) round($decided->filter(fn ($i) => $i->suggested_urgency === $i->final_urgency)->count() / $n * 100) : null,
        ];
    }

    private function assertOpen(ComplaintIntake $intake): void
    {
        if (! $intake->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This complaint has already been triaged.']);
        }
    }

    private function assertCategory(string $category, string $urgency): void
    {
        if (! config("triage.categories.{$category}")) {
            throw ValidationException::withMessages(['category' => 'Unknown category.']);
        }
        if (! isset(ComplaintIntake::URGENCIES[$urgency])) {
            throw ValidationException::withMessages(['urgency' => 'Unknown urgency.']);
        }
    }
}
