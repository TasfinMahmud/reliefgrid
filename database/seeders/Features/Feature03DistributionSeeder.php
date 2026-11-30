<?php

namespace Database\Seeders\Features;

use App\Enums\TokenStatus;
use App\Models\AssistanceCycle;
use App\Models\Block;
use App\Models\DistributionPoint;
use App\Models\DistributionSession;
use App\Models\Entitlement;
use App\Models\Token;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DistributionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Feature 3 – distribution points, yesterday's closed session (with offline
 * writes and exceptions) and today's open session.
 */
class Feature03DistributionSeeder extends Seeder
{
    public function run(): void
    {
        if (DistributionSession::count() > 0) {
            return;
        }
        // Stock comes from Feature 5: make sure its demo warehouses exist first.
        if (Warehouse::count() === 0 && class_exists(Feature05WarehouseSeeder::class)) {
            $this->call(Feature05WarehouseSeeder::class);
        }

        $cycle = AssistanceCycle::active()->first();
        $main = Warehouse::where('code', 'WH-MAIN')->first() ?? Warehouse::first();
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        if (! $cycle || ! $main || ! $field || ! $coordinator) {
            return;
        }
        $hub = Warehouse::where('code', 'WH-C5')->first() ?? $main;
        $block = fn (string $code) => Block::where('code', $code)->value('id');

        $dp1 = DistributionPoint::create(['code' => 'DP-1', 'name' => 'Market Road', 'block_id' => $block('B-04'), 'warehouse_id' => $main->id, 'is_active' => true]);
        DistributionPoint::create(['code' => 'DP-2', 'name' => 'Riverside', 'block_id' => $block('B-03'), 'warehouse_id' => $main->id, 'is_active' => true]);
        DistributionPoint::create(['code' => 'DP-5', 'name' => 'Lower Valley', 'block_id' => $block('B-05'), 'warehouse_id' => $hub->id, 'is_active' => true]);

        $service = app(DistributionService::class);
        $tokens = Entitlement::where('assistance_cycle_id', $cycle->id)->distinct()->orderBy('household_id')->pluck('household_id')
            ->map(fn ($id) => Token::where('household_id', $id)->where('status', TokenStatus::Active->value)->value('token_uid'))
            ->filter()->values();

        try {
            // Yesterday: a full day at DP-1, part of it offline, then closed.
            Carbon::setTestNow(now()->subDay()->setTime(8, 30));
            $yesterday = $service->openSession(['distribution_point_id' => $dp1->id, 'assistance_cycle_id' => $cycle->id, 'warehouse_id' => $main->id, 'session_date' => now()->toDateString()], $field);

            foreach ($tokens->take(5) as $i => $uid) {
                Carbon::setTestNow(now()->addMinutes(7));
                $service->issue($yesterday, ['token_uid' => $uid, 'proxy_name' => $i === 2 ? 'Rashida (daughter)' : null], $field);
            }

            // The network dropped for half an hour: these were queued on the tablet and synced later.
            $offlineAt = now()->addMinutes(5);
            Carbon::setTestNow(now()->addMinutes(40));
            $service->sync($yesterday, [
                ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $tokens[5], 'issued_at' => $offlineAt->toIso8601String()],
                ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $tokens[6], 'issued_at' => $offlineAt->copy()->addMinutes(6)->toIso8601String()],
                // the same household scanned again on a second tablet: flagged, not issued twice
                ['kind' => 'issue', 'client_uuid' => (string) Str::uuid(), 'token_uid' => $tokens[6], 'issued_at' => $offlineAt->copy()->addMinutes(9)->toIso8601String()],
                ['kind' => 'exception', 'client_uuid' => (string) Str::uuid(), 'type' => 'damaged_card', 'details' => 'Card soaked in rain, QR unreadable – household sent to help desk for a reissue.'],
            ], $field);

            // A lost card that was replaced is refused.
            $lost = Token::where('status', TokenStatus::Lost->value)->value('token_uid');
            if ($lost) {
                Carbon::setTestNow(now()->addMinutes(4));
                $service->issue($yesterday, ['token_uid' => $lost], $field);
            }
            Carbon::setTestNow(now()->addMinutes(10));
            $service->issue($yesterday, ['token_uid' => $tokens[7]], $field);

            Carbon::setTestNow(now()->setTime(15, 45));
            $service->closeSession($yesterday, $coordinator, 'All households in the morning list served except two absent families; leftover stock returned to WH-MAIN.');
        } finally {
            Carbon::setTestNow();
        }

        // Today: DP-1 is open again.
        $today = $service->openSession(['distribution_point_id' => $dp1->id, 'assistance_cycle_id' => $cycle->id, 'warehouse_id' => $main->id, 'session_date' => now()->toDateString()], $field);
        foreach ($tokens->slice(8, 3) as $uid) {
            $service->issue($today, ['token_uid' => $uid], $field);
        }
    }
}
