<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\ReportShare;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Feature 20 – two donor links: a live one for this month across the programme and an expired one
 * for last month's update on one block.
 */
class Feature20ReportingSeeder extends Seeder
{
    public function run(): void
    {
        if (ReportShare::count() > 0) {
            return;
        }
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first() ?? User::first();
        if (! $coordinator) {
            return;
        }
        ReportShare::create([
            'token' => 'demo-donor-'.str_repeat('0', 29),
            'label' => 'Monthly update for the donor consortium',
            'period_from' => now()->startOfMonth()->toDateString(),
            'period_to' => now()->toDateString(),
            'created_by' => $coordinator->id,
            'expires_at' => now()->addDays(config('reporting.share_expiry_days')),
            'views' => 3,
            'last_viewed_at' => now()->subDay(),
        ]);
        ReportShare::create([
            'token' => ReportShare::newToken(),
            'label' => 'Riverside flood response – November',
            'block_id' => Block::where('code', 'B-03')->value('id'),
            'period_from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'period_to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            'created_by' => $coordinator->id,
            'expires_at' => now()->subDays(3),
            'views' => 11,
            'last_viewed_at' => now()->subDays(5),
        ]);
    }
}
