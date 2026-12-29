<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\DamageAssessment;
use App\Models\Household;
use App\Models\ShelterRepairRequest;
use App\Models\User;
use App\Services\DamageGradingService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Feature 13 – five graded shelters after the December storm: one destroyed and still
 * occupied, one major linked to a repair request, two moderate, one minor draft.
 * The photos are drawn placeholders: each scene gives the share of open sky, the share of mud and
 * the amount of debris, chosen to fit the notes of that case.
 */
class Feature13DamageSeeder extends Seeder
{
    public function run(): void
    {
        if (DamageAssessment::count() > 0) {
            return;
        }
        $assessor = User::where('email', 'assessor@reliefgrid.test')->first();
        $field = User::where('email', 'field@reliefgrid.test')->first();
        if (! $assessor || ! $field) {
            return;
        }
        $grading = app(DamageGradingService::class);
        $blocks = Block::orderBy('code')->get()->keyBy('code');
        $households = Household::active()->with('block')->orderBy('id')->get();
        $hh = fn (string $blockCode) => $households->first(fn ($h) => $h->block?->code === $blockCode);
        $repairs = class_exists(ShelterRepairRequest::class) ? ShelterRepairRequest::open()->orderBy('id')->get() : collect();

        $cases = [
            // destroyed, family still inside – B-06 ridge, landslide
            ['block' => 'B-06', 'cause' => 'landslide', 'days' => 2, 'occupied' => true, 'final' => true, 'repair' => null,
                'checklist' => ['roof_damage_pct' => 90, 'wall_damage_pct' => 80, 'floor' => 'washed_out', 'structure' => 'collapsing', 'water' => 'wet', 'exposure' => 'slope'],
                'notes' => 'Rear wall pushed in by slope debris; frame leaning towards the path.', 'scenes' => [[0.58, 0.42, 1.00], [0.55, 0.45, 1.00]]],
            // major, linked to the first open repair request
            ['block' => 'B-01', 'cause' => 'storm', 'days' => 3, 'occupied' => true, 'final' => true, 'repair' => $repairs->get(0),
                'checklist' => ['roof_damage_pct' => 80, 'wall_damage_pct' => 50, 'floor' => 'intact', 'structure' => 'leaning', 'water' => 'wet', 'exposure' => 'none'],
                'notes' => 'Roof sheets torn off on the north side; bamboo frame loose.', 'scenes' => [[0.45, 0.00, 0.50], [0.40, 0.10, 0.60]]],
            // moderate – flood water entered
            ['block' => 'B-03', 'cause' => 'flood', 'days' => 4, 'occupied' => true, 'final' => true, 'repair' => $repairs->get(2),
                'checklist' => ['roof_damage_pct' => 10, 'wall_damage_pct' => 25, 'floor' => 'cracked', 'structure' => 'stable', 'water' => 'flooded', 'exposure' => 'stream'],
                'notes' => 'Water line 40 cm up the walls; floor cracked after it dried.', 'scenes' => [[0.00, 0.30, 0.25], [0.00, 0.35, 0.30]]],
            // moderate – fire damage
            ['block' => 'B-04', 'cause' => 'fire', 'days' => 6, 'occupied' => false, 'final' => true, 'repair' => null,
                'checklist' => ['roof_damage_pct' => 60, 'wall_damage_pct' => 35, 'floor' => 'intact', 'structure' => 'leaning', 'water' => 'dry', 'exposure' => 'none'],
                'notes' => 'Cooking fire burnt the kitchen corner and part of the roof; family hosted by neighbours.', 'scenes' => [[0.50, 0.00, 0.80], [0.42, 0.05, 0.90]]],
            // minor – draft, field officer
            ['block' => 'B-02', 'cause' => 'wear', 'days' => 1, 'occupied' => true, 'final' => false, 'repair' => null,
                'checklist' => ['roof_damage_pct' => 15, 'wall_damage_pct' => 5, 'floor' => 'intact', 'structure' => 'stable', 'water' => 'wet', 'exposure' => 'none'],
                'notes' => 'Tarpaulin worn through at the ridge; drips when it rains.', 'scenes' => [[0.20, 0.00, 0.20]]],
        ];

        foreach ($cases as $i => $c) {
            $block = $blocks->get($c['block']);
            $household = $c['repair']?->household ?? $hh($c['block']);
            if (! $block) {
                continue;
            }
            $files = [];
            foreach ($c['scenes'] as $n => $scene) {
                $file = $this->placeholderPhoto(sprintf('DA-%05d photo %d', $i + 1, $n + 1), $scene);
                if ($file) {
                    $files[] = $file;
                }
            }
            $assessment = $grading->create([
                'household_id' => $household?->id, 'block_id' => $block->id, 'shelter_repair_request_id' => $c['repair']?->id,
                'shelter_number' => $household?->shelter_number, 'cause' => $c['cause'], 'damaged_on' => now()->subDays($c['days'] + 1)->toDateString(),
                'occupied' => $c['occupied'], 'notes' => $c['notes'], 'assessed_at' => now()->subDays($c['days'])->setTime(10, 30),
            ] + $c['checklist'], $files, $c['final'] ? $assessor : $field);
            if ($c['final'] && $files !== []) {
                $grading->finalise($assessment, $assessor);
            }
        }
    }

    /**
     * A drawn shelter scene (needs the GD extension): open sky where the roof is gone, mud or silt
     * on the floor, dark debris lines. It is drawn the way ml-service/train.py draws the pictures
     * the stand-in photo model learned from, so the model has something sensible to say in the demo.
     *
     * @param  array{0: float, 1: float, 2: float}  $scene  share of open sky (0–0.6), share of mud (0–0.5), debris (0–1)
     */
    private function placeholderPhoto(string $caption, array $scene): ?UploadedFile
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        [$sky, $mud, $debris] = $scene;
        $rng = new Randomizer(new Mt19937(crc32($caption)));       // the same picture on every seed
        [$w, $h] = [160, 120];
        $small = imagecreatetruecolor($w, $h);
        $wall = [[190, 180, 160], [170, 165, 150], [200, 195, 175]][$rng->getInt(0, 2)];
        for ($x = 0; $x < $w; $x++) {
            for ($y = 0; $y < $h; $y++) {
                $d = $rng->getInt(-18, 18);
                imagesetpixel($small, $x, $y, imagecolorallocate($small, $wall[0] + $d, $wall[1] + $d, $wall[2] + $d));
            }
        }
        $skyLine = (int) round($h * $sky);
        if ($sky > 0) {
            imagefilledrectangle($small, 0, 0, $w, $skyLine, imagecolorallocate($small, $rng->getInt(110, 150), $rng->getInt(160, 190), $rng->getInt(220, 250)));
        }
        if ($mud > 0) {
            imagefilledrectangle($small, 0, (int) round($h * (1 - $mud)), $w, $h, imagecolorallocate($small, $rng->getInt(120, 160), $rng->getInt(90, 115), $rng->getInt(40, 70)));
        }
        for ($i = 0; $i < (int) ($debris * 120); $i++) {
            $grey = $rng->getInt(20, 70);
            [$x, $y] = [$rng->getInt(0, $w), $rng->getInt($skyLine, $h)];
            imagesetthickness($small, $rng->getInt(1, 3));
            imageline($small, $x, $y, $x + $rng->getInt(-15, 15), $y + $rng->getInt(-10, 10), imagecolorallocate($small, $grey, $grey, $grey));
        }
        $image = imagecreatetruecolor($w * 4, $h * 4);
        imagecopyresized($image, $small, 0, 0, 0, 0, $w * 4, $h * 4, $w, $h);
        imagestring($image, 3, 11, 461, $caption.' - drawn placeholder for the demo', imagecolorallocate($image, 30, 30, 30));
        imagestring($image, 3, 10, 460, $caption.' - drawn placeholder for the demo', imagecolorallocate($image, 255, 255, 255));
        $tmp = tempnam(sys_get_temp_dir(), 'dmg').'.jpg';
        imagejpeg($image, $tmp, 85);
        imagedestroy($small);
        imagedestroy($image);

        return new UploadedFile($tmp, str_replace(' ', '-', strtolower($caption)).'.jpg', 'image/jpeg', null, true);
    }
}
