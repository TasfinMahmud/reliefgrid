<?php

namespace Database\Seeders\Features;

use App\Models\FuelEnrolment;
use App\Models\Household;
use App\Models\Item;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\FuelService;
use App\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * Feature 17 – twelve households enrolled over the last three months with refills on their
 * rhythm, two overdue, one with repeated early refills, one suspended after a safety check,
 * one that left the camp. LPG stock is received into the main warehouse first (Feature 5).
 */
class Feature17FuelSeeder extends Seeder
{
    public function run(): void
    {
        if (FuelEnrolment::count() > 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        $warehouseOfficer = User::where('email', 'warehouse@reliefgrid.test')->first();
        if (! $field || ! $coordinator) {
            return;
        }
        $fuel = app(FuelService::class);
        $warehouse = Warehouse::where('code', 'WH-MAIN')->first() ?? Warehouse::first();
        $lpg = Item::where('code', config('fuel.item_code'))->first();
        if ($warehouse && $lpg && $warehouseOfficer && class_exists(StockService::class) && $warehouse->batches()->where('item_id', $lpg->id)->doesntExist()) {
            app(StockService::class)->receive($warehouse, $lpg, ['batch_number' => 'LPG-2026-09', 'quantity' => 120, 'expiry_date' => null, 'received_at' => now()->subDays(100)->toDateString(), 'supplier' => 'Omera LPG'], $warehouseOfficer);
        }
        $warehouseId = $warehouse?->id;

        $households = Household::active()->with('block')->orderBy('id')->get();
        // [household index, days since enrolment, refill offsets (days after enrolment), note]
        $plan = [
            [0, 95, [40, 82], null],                    // size 1 (45 d): on time, due soon
            [1, 92, [30, 60, 88], null],                // size 6 (30 d): on time
            [2, 90, [22, 44, 66, 88], null],            // size 3 → 45 d? size 3 → 45; refills every 22 d = early ×4 → review
            [3, 88, [28, 58], null],                    // size 8 (21 d) – last refill 30 d ago → overdue
            [4, 85, [45], null],                        // size 5 (30 d) – last 40 d ago → due/overdue borderline
            [6, 80, [30, 60], null],
            [7, 75, [], 'Went back to firewood; no refill collected'], // overdue
            [8, 70, [31, 62], null],
            [9, 60, [29], 'suspended'],                 // safety issues
            [10, 50, [21, 42], null],
            [11, 40, [30], 'exited'],                   // relocated
            [13, 20, [], null],                         // fresh enrolment
        ];
        foreach ($plan as [$i, $daysAgo, $refills, $note]) {
            $h = $households[$i] ?? null;
            if (! $h) {
                continue;
            }
            $enrolledAt = now()->subDays($daysAgo)->setTime(10, 0);
            $enrolment = $fuel->enrol($h, ['warehouse_id' => $warehouseId, 'cylinder_serial' => 'CYL-'.(1000 + $i), 'stove_serial' => 'STV-'.(500 + $i), 'enrolled_at' => $enrolledAt], $field);
            foreach ($refills as $n => $offset) {
                $at = $enrolledAt->copy()->addDays($offset);
                if ($at->isFuture()) {
                    continue;
                }
                $fuel->refill($enrolment->fresh(), ['warehouse_id' => $warehouseId, 'cylinder_serial_out' => 'CYL-'.(2000 + $i * 10 + $n), 'distributed_at' => $at,
                    'reason' => 'Household says the cylinder ran out early (large cooking for a wedding)'], $field);
            }
            if ($note === 'suspended') {
                $fuel->safetyCheck($enrolment->fresh(), 'issues', 'Hose cracked near the regulator; replacement ordered.', $field, now()->subDays(5));
            } elseif ($note === 'exited') {
                $fuel->exit($enrolment->fresh(), 'Family relocated to Camp 7 on '.now()->subDays(3)->format('d M'), $coordinator);
            } elseif ($note) {
                $enrolment->fresh()->update(['notes' => $note]);
            }
        }
    }
}
