<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\Partner;
use App\Models\User;
use App\Services\PartnerDirectoryService;
use Illuminate\Database\Seeder;

/**
 * Feature 8 – five partner organisations and the services they run across the
 * demo blocks, leaving a few deliberate gaps (no protection or psychosocial
 * service reaches Camp 5) so the coverage map has something to show.
 */
class Feature08PartnerSeeder extends Seeder
{
    public function run(): void
    {
        if (Partner::count() > 0) {
            return;
        }
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        if (! $coordinator) {
            return;
        }
        $directory = app(PartnerDirectoryService::class);
        $blocks = Block::orderBy('code')->get()->keyBy('code');
        $ids = fn (array $codes) => $blocks->whereIn('code', $codes)->pluck('id')->all();

        $partners = [
            ['name' => 'Camp Health Partners', 'type' => 'ngo', 'focal_name' => 'Dr. Farhana Islam', 'focal_phone' => '01811100001', 'focal_email' => 'farhana@chp.example', 'services' => [
                ['name' => 'Primary health post – Market Road', 'category' => 'health', 'location' => 'Container clinic beside the B-04 market', 'opening_hours' => 'Sat–Thu 09:00–16:00', 'daily_capacity' => 120, 'blocks' => ['B-01', 'B-02', 'B-03', 'B-04']],
                ['name' => 'Outpatient therapeutic feeding (children under 5)', 'category' => 'nutrition', 'location' => 'Health post, room 2', 'opening_hours' => 'Sun, Tue, Thu 09:00–13:00', 'daily_capacity' => 40, 'referral_required' => true, 'blocks' => ['B-01', 'B-02', 'B-03', 'B-04', 'B-05', 'B-06']],
            ]],
            ['name' => 'Protection Working Group (UNHCR)', 'type' => 'un', 'focal_name' => 'Samuel Okoro', 'focal_phone' => '01811100002', 'focal_email' => 'okoro@unhcr.example', 'services' => [
                ['name' => 'Protection desk and case management', 'category' => 'protection', 'description' => 'GBV, child protection and persons with specific needs. Confidential.', 'location' => 'Community centre, Camp 4', 'opening_hours' => 'Sat–Thu 09:00–17:00', 'referral_required' => true, 'blocks' => ['B-01', 'B-02', 'B-03', 'B-04']],
                ['name' => 'Legal aid – documentation and family reunification', 'category' => 'legal', 'location' => 'Community centre, Camp 4', 'opening_hours' => 'Mon & Wed 10:00–15:00', 'daily_capacity' => 25, 'blocks' => ['B-01', 'B-02', 'B-03', 'B-04', 'B-05', 'B-06']],
            ]],
            ['name' => 'Water and Sanitation Alliance', 'type' => 'ngo', 'focal_name' => 'Tanjila Rahman', 'focal_phone' => '01811100003', 'services' => [
                ['name' => 'Water point and latrine repair team', 'category' => 'wash', 'location' => 'Reported through block volunteers', 'opening_hours' => 'Daily 08:00–17:00', 'blocks' => ['B-01', 'B-02', 'B-03', 'B-04', 'B-05', 'B-06']],
                ['name' => 'Hygiene promotion sessions', 'category' => 'wash', 'location' => 'Block meeting points', 'opening_hours' => 'Weekly per block', 'blocks' => ['B-03', 'B-04', 'B-05']],
            ]],
            ['name' => 'Hope Psychosocial Centre', 'type' => 'community', 'focal_name' => 'Nasrin Sultana', 'focal_phone' => '01811100004', 'services' => [
                ['name' => 'Psychosocial counselling and women-friendly space', 'category' => 'psychosocial', 'location' => 'Women-friendly space, Hillside North', 'opening_hours' => 'Sat–Thu 10:00–16:00', 'daily_capacity' => 30, 'blocks' => ['B-01', 'B-02', 'B-04']],
                ['name' => 'Child-friendly space and learning centre', 'category' => 'education', 'location' => 'Learning centre, B-03', 'opening_hours' => 'Sat–Thu 08:00–12:00', 'blocks' => ['B-03', 'B-04']],
            ]],
            ['name' => 'Camp 5 Livelihood Cooperative', 'type' => 'community', 'focal_name' => 'Abu Taher', 'focal_phone' => '01811100005', 'services' => [
                ['name' => 'Skills training and cash-for-work registration', 'category' => 'livelihoods', 'location' => 'Camp 5 hub', 'opening_hours' => 'Sun–Thu 09:00–13:00', 'daily_capacity' => 15, 'blocks' => ['B-05', 'B-06']],
                ['name' => 'Mobility aids and disability support (pilot ended)', 'category' => 'disability', 'location' => 'Camp 5 hub', 'status' => 'closed', 'valid_to' => now()->subMonth()->toDateString(), 'blocks' => ['B-05', 'B-06']],
            ]],
        ];

        foreach ($partners as $p) {
            $services = $p['services'];
            unset($p['services']);
            $partner = $directory->createPartner($p);
            foreach ($services as $s) {
                $blockIds = $ids($s['blocks']);
                unset($s['blocks']);
                $directory->createService($partner, $s + ['block_ids' => $blockIds], $coordinator);
            }
        }
    }
}
