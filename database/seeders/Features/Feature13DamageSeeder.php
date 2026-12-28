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

/**
 * Feature 13 – five graded shelters after the December storm: one destroyed and still
 * occupied, one major linked to a repair request, two moderate, one minor draft.
 * Photos are generated placeholders (plain images with a caption) so the pages show them.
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
                'notes' => 'Rear wall pushed in by slope debris; frame leaning towards the path.', 'colors' => [[90, 70, 50], [120, 100, 80]]],
            // major, linked to the first open repair request
            ['block' => 'B-01', 'cause' => 'storm', 'days' => 3, 'occupied' => true, 'final' => true, 'repair' => $repairs->get(0),
                'checklist' => ['roof_damage_pct' => 80, 'wall_damage_pct' => 50, 'floor' => 'intact', 'structure' => 'leaning', 'water' => 'wet', 'exposure' => 'none'],
                'notes' => 'Roof sheets torn off on the north side; bamboo frame loose.', 'colors' => [[70, 110, 150], [160, 140, 110]]],
            // moderate – flood water entered
            ['block' => 'B-03', 'cause' => 'flood', 'days' => 4, 'occupied' => true, 'final' => true, 'repair' => $repairs->get(2),
                'checklist' => ['roof_damage_pct' => 10, 'wall_damage_pct' => 25, 'floor' => 'cracked', 'structure' => 'stable', 'water' => 'flooded', 'exposure' => 'stream'],
                'notes' => 'Water line 40 cm up the walls; floor cracked after it dried.', 'colors' => [[100, 120, 140], [130, 130, 120]]],
            // moderate – fire damage
            ['block' => 'B-04', 'cause' => 'fire', 'days' => 6, 'occupied' => false, 'final' => true, 'repair' => null,
                'checklist' => ['roof_damage_pct' => 60, 'wall_damage_pct' => 35, 'floor' => 'intact', 'structure' => 'leaning', 'water' => 'dry', 'exposure' => 'none'],
                'notes' => 'Cooking fire burnt the kitchen corner and part of the roof; family hosted by neighbours.', 'colors' => [[60, 60, 60], [150, 90, 60]]],
            // minor – draft, field officer
            ['block' => 'B-02', 'cause' => 'wear', 'days' => 1, 'occupied' => true, 'final' => false, 'repair' => null,
                'checklist' => ['roof_damage_pct' => 15, 'wall_damage_pct' => 5, 'floor' => 'intact', 'structure' => 'stable', 'water' => 'wet', 'exposure' => 'none'],
                'notes' => 'Tarpaulin worn through at the ridge; drips when it rains.', 'colors' => [[110, 140, 110]]],
        ];

        foreach ($cases as $i => $c) {
            $block = $blocks->get($c['block']);
            $household = $c['repair']?->household ?? $hh($c['block']);
            if (! $block) {
                continue;
            }
            $files = [];
            foreach ($c['colors'] as $n => $rgb) {
                $file = $this->placeholderPhoto(sprintf('DA-%05d photo %d', $i + 1, $n + 1), $rgb);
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

    /** A plain JPEG with a caption, so the demo has something to show (needs the GD extension). */
    private function placeholderPhoto(string $caption, array $rgb): ?UploadedFile
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $image = imagecreatetruecolor(640, 480);
        imagefilledrectangle($image, 0, 0, 640, 480, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
        imagefilledrectangle($image, 60, 300, 580, 460, imagecolorallocate($image, max(0, $rgb[0] - 40), max(0, $rgb[1] - 40), max(0, $rgb[2] - 40)));
        imagestring($image, 5, 24, 20, $caption, imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 3, 24, 44, 'placeholder photo for the demo', imagecolorallocate($image, 230, 230, 230));
        $tmp = tempnam(sys_get_temp_dir(), 'dmg').'.jpg';
        imagejpeg($image, $tmp, 80);
        imagedestroy($image);

        return new UploadedFile($tmp, str_replace(' ', '-', strtolower($caption)).'.jpg', 'image/jpeg', null, true);
    }
}
