<?php

namespace App\Services;

use App\Enums\DamageGrade;
use App\Models\Block;
use App\Models\DamageAssessment;
use App\Models\DamagePhoto;
use App\Models\Household;
use App\Models\ShelterRepairEvent;
use App\Models\ShelterRepairRequest;
use App\Models\User;
use App\Support\MlService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Feature 13 – Damage severity grading from photos.
 *
 * The assessor photographs the shelter and answers a short checklist of what the
 * photos show; every answer adds points (config/damage.php) and the sum gives the
 * grade (minor, moderate, major, destroyed) with a recommended response and
 * material kit. The photos are stored as evidence with their GPS position when
 * they carry one. When an ML service is configured (config/ml.php) the photos and
 * checklist are sent to its /damage endpoint, which may adjust the score; the
 * adjustment is shown as its own driver so the grade stays explainable. A final
 * assessment sets the severity of the linked Feature 12 repair request.
 */
class DamageGradingService
{
    // ------------------------------------------------------------------
    // Grading (pure function of the checklist)
    // ------------------------------------------------------------------

    /**
     * @param  array<string,mixed>  $c  roof_damage_pct, wall_damage_pct, floor, structure, water, exposure
     * @return array{score: float, grade: DamageGrade, drivers: array<int, array{factor: string, value: string, points: float}>}
     */
    public function grade(array $c, float $photoAdjustment = 0, ?string $photoNote = null): array
    {
        $p = config('damage.points');
        $drivers = [];
        $roof = min(100, max(0, (float) ($c['roof_damage_pct'] ?? 0)));
        $wall = min(100, max(0, (float) ($c['wall_damage_pct'] ?? 0)));
        $drivers[] = ['factor' => 'Roof damaged', 'value' => $roof.'%', 'points' => round($roof / 100 * $p['roof_damage_pct'], 1)];
        $drivers[] = ['factor' => 'Walls damaged', 'value' => $wall.'%', 'points' => round($wall / 100 * $p['wall_damage_pct'], 1)];
        $drivers[] = ['factor' => 'Floor', 'value' => DamageAssessment::FLOOR[$c['floor'] ?? 'intact'] ?? 'Intact', 'points' => (float) ($p['floor'][$c['floor'] ?? 'intact'] ?? 0)];
        $drivers[] = ['factor' => 'Structure', 'value' => DamageAssessment::STRUCTURE[$c['structure'] ?? 'stable'] ?? 'Stable', 'points' => (float) ($p['structure'][$c['structure'] ?? 'stable'] ?? 0)];
        $drivers[] = ['factor' => 'Water', 'value' => DamageAssessment::WATER[$c['water'] ?? 'dry'] ?? 'Dry', 'points' => (float) ($p['water'][$c['water'] ?? 'dry'] ?? 0)];
        $drivers[] = ['factor' => 'Hazard exposure', 'value' => DamageAssessment::EXPOSURE[$c['exposure'] ?? 'none'] ?? 'None', 'points' => (float) (config('damage.exposure')[$c['exposure'] ?? 'none'] ?? 0)];
        if ($photoAdjustment != 0 || $photoNote !== null) {
            $drivers[] = ['factor' => 'Photo model', 'value' => $photoNote ?? ($photoAdjustment > 0 ? 'more damage visible than the checklist says' : 'less damage visible than the checklist says'), 'points' => round($photoAdjustment, 1)];
        }
        $score = round(min(100, max(0, array_sum(array_column($drivers, 'points')))), 1);

        return ['score' => $score, 'grade' => DamageGrade::fromScore($score), 'drivers' => $drivers];
    }

    // ------------------------------------------------------------------
    // Photo analysis
    // ------------------------------------------------------------------

    /**
     * Simple picture statistics (brightness, contrast) for the record; no grading is derived from them locally.
     *
     * @return array<string,float|int>|null
     */
    public function photoFeatures(string $path): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! is_file($path)) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            return null;
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $step = max(1, (int) floor(max($w, $h) / 64));
        $sum = 0;
        $sumSq = 0;
        $n = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $rgb = imagecolorat($image, $x, $y);
                $lum = (0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF)) / 255;
                $sum += $lum;
                $sumSq += $lum * $lum;
                $n++;
            }
        }
        imagedestroy($image);
        if ($n === 0) {
            return null;
        }
        $mean = $sum / $n;

        return ['width' => $w, 'height' => $h, 'brightness' => round($mean, 3), 'contrast' => round(sqrt(max(0, $sumSq / $n - $mean * $mean)), 3)];
    }

    /**
     * Ask the ML service to look at the photos. Returns the score adjustment (points) and per-photo features,
     * or null when no service is configured or it does not answer.
     *
     * @param  string[]  $paths
     * @return array{adjustment: float, features: array<int, array>, note: ?string}|null
     */
    public function photoModel(array $paths, array $checklist): ?array
    {
        $url = MlService::url();
        if (! $url || $paths === []) {
            return null;
        }
        try {
            $photos = [];
            foreach ($paths as $path) {
                if (is_file($path)) {
                    $photos[] = ['name' => basename($path), 'content' => base64_encode((string) file_get_contents($path))];
                }
            }
            $response = Http::timeout((int) config('ml.timeout', 5))->post(rtrim($url, '/').'/damage', ['checklist' => $checklist, 'photos' => $photos])->throw()->json();
            if (! is_array($response) || ! array_key_exists('adjustment', $response)) {
                return null;
            }

            $note = $response['reasons'][0]['note'] ?? null;   // what the model saw, in words

            return ['adjustment' => max(-15, min(15, round((float) $response['adjustment'], 1))), 'features' => $response['photos'] ?? [],
                'note' => is_string($note) ? mb_substr($note, 0, 200) : null];
        } catch (\Throwable $e) {
            MlService::failed($e);
            Log::warning('Damage grading: ML service unavailable, grading from the checklist only.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    // ------------------------------------------------------------------
    // Assessments
    // ------------------------------------------------------------------

    /**
     * @param  array<string,mixed>  $data
     * @param  UploadedFile[]  $files
     */
    public function create(array $data, array $files, User $actor): DamageAssessment
    {
        $household = ! empty($data['household_id']) ? Household::find($data['household_id']) : null;
        $repair = ! empty($data['shelter_repair_request_id']) ? ShelterRepairRequest::find($data['shelter_repair_request_id']) : null;
        $blockId = $data['block_id'] ?? $household?->block_id ?? $repair?->block_id;
        if (! $blockId) {
            throw ValidationException::withMessages(['block_id' => 'Choose the block of the shelter.']);
        }
        $checklist = $this->checklist($data);

        return DB::transaction(function () use ($data, $files, $actor, $household, $repair, $blockId, $checklist) {
            $assessment = DamageAssessment::create([
                'code' => DamageAssessment::nextCode(),
                'household_id' => $household?->id ?? $repair?->household_id,
                'block_id' => $blockId,
                'shelter_repair_request_id' => $repair?->id,
                'shelter_number' => $data['shelter_number'] ?? $household?->shelter_number,
                'cause' => $data['cause'],
                'damaged_on' => $data['damaged_on'] ?? null,
                'checklist' => $checklist,
                'score' => 0, 'grade' => DamageGrade::Minor, 'drivers' => [],
                'occupied' => (bool) ($data['occupied'] ?? true),
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
                'assessed_by' => $actor->id,
                'assessed_at' => $data['assessed_at'] ?? now(),
            ]);
            $this->storePhotos($assessment, $files, $actor);
            $this->regrade($assessment);

            return $assessment;
        });
    }

    /** @param array<string,mixed> $data */
    public function update(DamageAssessment $assessment, array $data, User $actor): DamageAssessment
    {
        $this->assertDraft($assessment);
        $assessment->fill([
            'cause' => $data['cause'] ?? $assessment->cause,
            'damaged_on' => $data['damaged_on'] ?? $assessment->damaged_on,
            'shelter_number' => $data['shelter_number'] ?? $assessment->shelter_number,
            'checklist' => $this->checklist($data + $assessment->checklist),
            'occupied' => array_key_exists('occupied', $data) ? (bool) $data['occupied'] : $assessment->occupied,
            'notes' => $data['notes'] ?? $assessment->notes,
        ]);
        $this->regrade($assessment);

        return $assessment;
    }

    /** @param UploadedFile[] $files */
    public function addPhotos(DamageAssessment $assessment, array $files, User $actor): DamageAssessment
    {
        $this->assertDraft($assessment);
        if ($assessment->photos()->count() + count($files) > (int) config('damage.max_photos')) {
            throw ValidationException::withMessages(['photos' => 'At most '.config('damage.max_photos').' photos per assessment.']);
        }
        $this->storePhotos($assessment, $files, $actor);
        $this->regrade($assessment);

        return $assessment;
    }

    /** Lock the assessment and carry its grade to the linked Feature 12 request. */
    public function finalise(DamageAssessment $assessment, User $actor): DamageAssessment
    {
        $this->assertDraft($assessment);
        if ($assessment->photos()->count() === 0) {
            throw ValidationException::withMessages(['photos' => 'Add at least one photo of the damage before finalising.']);
        }

        return DB::transaction(function () use ($assessment, $actor) {
            $assessment->fill(['status' => 'final', 'finalised_at' => now()])->save();
            $repair = $assessment->repairRequest;
            if ($repair && ! $repair->status->isTerminal()) {
                $severity = config('damage.repair_severity')[$assessment->grade->value];
                $repair->fill(['severity' => $severity])->save();
                ShelterRepairEvent::create([
                    'shelter_repair_request_id' => $repair->id, 'user_id' => $actor->id, 'action' => 'damage_graded',
                    'from_status' => $repair->status->value, 'to_status' => $repair->status->value,
                    'note' => sprintf('Damage graded %s (%s/100) in assessment %s; severity set to %s.', $assessment->grade->label(), $assessment->score, $assessment->code, ucfirst($severity)),
                ]);
            }

            return $assessment;
        });
    }

    /**
     * Grades per block for the overview.
     *
     * @return Collection<string, array{block: Block, counts: array<string,int>, worst: ?DamageGrade}>
     */
    public function byBlock(): Collection
    {
        return DamageAssessment::final()->with('block')->get()->groupBy('block_id')->map(function (Collection $rows) {
            $counts = [];
            foreach (DamageGrade::cases() as $g) {
                $counts[$g->value] = $rows->where('grade', $g)->count();
            }
            $worst = $rows->sortByDesc(fn (DamageAssessment $a) => $a->grade->rank())->first()?->grade;

            return ['block' => $rows->first()->block, 'counts' => $counts, 'worst' => $worst, 'total' => $rows->count()];
        })->sortByDesc(fn ($row) => ($row['worst']?->rank() ?? 0) * 1000 + $row['total']);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /** @param array<string,mixed> $data */
    private function checklist(array $data): array
    {
        return [
            'roof_damage_pct' => (int) min(100, max(0, (int) ($data['roof_damage_pct'] ?? 0))),
            'wall_damage_pct' => (int) min(100, max(0, (int) ($data['wall_damage_pct'] ?? 0))),
            'floor' => isset(DamageAssessment::FLOOR[$data['floor'] ?? '']) ? $data['floor'] : 'intact',
            'structure' => isset(DamageAssessment::STRUCTURE[$data['structure'] ?? '']) ? $data['structure'] : 'stable',
            'water' => isset(DamageAssessment::WATER[$data['water'] ?? '']) ? $data['water'] : 'dry',
            'exposure' => isset(DamageAssessment::EXPOSURE[$data['exposure'] ?? '']) ? $data['exposure'] : 'none',
        ];
    }

    /** @param UploadedFile[] $files */
    private function storePhotos(DamageAssessment $assessment, array $files, User $actor): void
    {
        $exif = class_exists(ShelterRepairService::class) ? app(ShelterRepairService::class) : null;
        foreach ($files as $file) {
            $geo = $exif?->extractExifGps($file->getRealPath());
            $path = $file->store('damage-photos/'.$assessment->code, 'public');
            $assessment->photos()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'latitude' => $geo['latitude'] ?? null,
                'longitude' => $geo['longitude'] ?? null,
                'geo_source' => $geo ? 'exif' : 'none',
                'captured_at' => $geo['captured_at'] ?? null,
                'features' => $this->photoFeatures($file->getRealPath()),
                'uploaded_by' => $actor->id,
            ]);
        }
    }

    /** Recompute score, grade and drivers (checklist, plus the photo model when a service is configured). */
    private function regrade(DamageAssessment $assessment): void
    {
        $paths = $assessment->photos()->get()->map(fn (DamagePhoto $p) => Storage::disk('public')->path($p->path))->all();
        $model = $this->photoModel($paths, $assessment->checklist);
        $result = $this->grade($assessment->checklist, $model['adjustment'] ?? 0, $model['note'] ?? null);
        $assessment->fill([
            'score' => $result['score'], 'grade' => $result['grade'], 'drivers' => $result['drivers'],
            'photo_adjustment' => $model['adjustment'] ?? 0, 'method' => $model ? 'ml-service' : 'checklist',
        ])->save();
        if ($model && ! empty($model['features'])) {
            foreach ($assessment->photos()->get() as $i => $photo) {
                if (isset($model['features'][$i]) && is_array($model['features'][$i])) {
                    $photo->update(['features' => array_merge($photo->features ?? [], $model['features'][$i])]);
                }
            }
        }
    }

    private function assertDraft(DamageAssessment $assessment): void
    {
        if ($assessment->isFinal()) {
            throw ValidationException::withMessages(['status' => 'This assessment is final and cannot be changed.']);
        }
    }
}
