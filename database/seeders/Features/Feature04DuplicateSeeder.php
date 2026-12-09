<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\Household;
use App\Models\ReviewFlag;
use App\Models\User;
use App\Services\DuplicateDetectionService;
use App\Services\HouseholdService;
use Illuminate\Database\Seeder;

/**
 * Feature 4 – a few look-alike registrations and implausible records, then a scan
 * so the review queue has something to show: one very likely duplicate (same phone,
 * same shelter, spelling variant of the name), one likely duplicate (same shelter,
 * similar name), a phone shared by three households, and two data anomalies.
 */
class Feature04DuplicateSeeder extends Seeder
{
    public function run(): void
    {
        if (ReviewFlag::count() > 0 || Household::count() === 0) {
            return;
        }
        $service = app(HouseholdService::class);
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        if (! $field) {
            return;
        }
        $blocks = Block::orderBy('code')->get()->keyBy('code');

        $register = function (array $data) use ($service, $field) {
            return $service->register($data + ['consent_given' => true], $field);
        };

        // Very likely duplicate of HH-000002 (Fatema Begum): same phone and shelter, name spelt differently.
        if ($fatema = Household::where('head_name', 'Fatema Begum')->first()) {
            $register(['block_id' => $fatema->block_id, 'head_name' => 'Fatema Begam', 'head_sex' => 'female', 'head_age' => ($fatema->head_age ?? 30) + 1,
                'phone' => $fatema->phone, 'household_size' => $fatema->household_size, 'shelter_number' => $fatema->shelter_number]);
        }
        // Likely duplicate of HH-000003 (Mohammad Hasan): same block and shelter, similar name, no phone.
        if ($hasan = Household::where('head_name', 'Mohammad Hasan')->first()) {
            $register(['block_id' => $hasan->block_id, 'head_name' => 'Mohammed Hassan', 'head_sex' => 'male', 'head_age' => ($hasan->head_age ?? 36) + 2,
                'phone' => null, 'household_size' => $hasan->household_size, 'shelter_number' => $hasan->shelter_number]);
        }
        // A phone number used by three households (two brothers registered with the eldest's phone).
        if ($noor = Household::whereNotNull('phone')->where('head_name', 'Noor Alam')->first()) {
            $register(['block_id' => $blocks->get('B-02')?->id ?? $noor->block_id, 'head_name' => 'Rafiq Mia', 'head_sex' => 'male', 'head_age' => 41,
                'phone' => $noor->phone, 'household_size' => 2, 'shelter_number' => 'B-02-S31']);
            $register(['block_id' => $blocks->get('B-06')?->id ?? $noor->block_id, 'head_name' => 'Jamila Khatun', 'head_sex' => 'female', 'head_age' => 58,
                'phone' => $noor->phone, 'household_size' => 7, 'shelter_number' => 'B-06-S18']);
        }
        // Implausible data: a 16-member household and a 14-year-old head of household.
        $register(['block_id' => $blocks->get('B-05')?->id ?? Block::first()->id, 'head_name' => 'Rahim Uddin', 'head_sex' => 'male', 'head_age' => 52,
            'phone' => '01799001122', 'household_size' => 16, 'shelter_number' => 'B-05-S27']);
        $register(['block_id' => $blocks->get('B-04')?->id ?? Block::first()->id, 'head_name' => 'Sumi Akter', 'head_sex' => 'female', 'head_age' => 14,
            'phone' => null, 'household_size' => 3, 'shelter_number' => 'B-04-S22']);

        $detector = app(DuplicateDetectionService::class);
        $detector->scan($coordinator);

        // One flag already reviewed, so the history view has an example.
        $shared = ReviewFlag::pending()->anomalies()->where('rule', 'shared_phone')
            ->whereHas('household', fn ($q) => $q->where('head_name', 'Rafiq Mia'))->first();
        if ($shared && $coordinator) {
            $detector->dismiss($shared, $coordinator, 'Brothers living in separate shelters share the eldest brother\'s phone. Verified by the block leader.');
        }
    }
}
