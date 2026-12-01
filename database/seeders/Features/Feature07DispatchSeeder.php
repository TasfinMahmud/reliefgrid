<?php

namespace Database\Seeders\Features;

use App\Enums\DispatchStatus;
use App\Models\Block;
use App\Models\Dispatch;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\DispatchService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Feature 7 – vehicles and four dispatches: delivered with a shortage, delivered
 * in full, in transit, and planned.
 */
class Feature07DispatchSeeder extends Seeder
{
    public function run(): void
    {
        if (Vehicle::count() > 0) {
            return;
        }
        if (Warehouse::count() === 0 && class_exists(Feature05WarehouseSeeder::class)) {
            $this->call(Feature05WarehouseSeeder::class);
        }

        $officer = User::where('email', 'warehouse@reliefgrid.test')->first();
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $main = Warehouse::where('code', 'WH-MAIN')->first();
        if (! $officer || ! $field || ! $main) {
            return;
        }
        $hub = Warehouse::where('code', 'WH-C5')->first() ?? $main;
        $block = fn (string $code) => Block::where('code', $code)->value('id');

        $truck = Vehicle::create(['registration_number' => 'COX-TA-11-2345', 'type' => 'truck', 'capacity_kg' => 3000, 'driver_name' => 'Abdul Karim', 'driver_phone' => '01711-224466', 'is_active' => true]);
        $pickup = Vehicle::create(['registration_number' => 'COX-HA-12-0911', 'type' => 'pickup', 'capacity_kg' => 1000, 'driver_name' => 'Shafiqul Islam', 'driver_phone' => '01819-553311', 'is_active' => true]);
        $tomtom = Vehicle::create(['registration_number' => 'CTG-THA-21-4410', 'type' => 'tomtom', 'capacity_kg' => 300, 'driver_name' => 'Mizanur Rahman', 'driver_phone' => '01556-907070', 'is_active' => true]);
        Vehicle::create(['registration_number' => 'COX-TA-11-0099', 'type' => 'truck', 'capacity_kg' => 5000, 'driver_name' => null, 'is_active' => false, 'notes' => 'In the workshop – gearbox repair.']);

        $service = app(DispatchService::class);
        $add = function (Dispatch $dispatch, Warehouse $warehouse, string $itemCode, float $qty) use ($service, $officer) {
            $item = Item::where('code', $itemCode)->first();
            $batch = $item ? StockBatch::where('warehouse_id', $warehouse->id)->where('item_id', $item->id)->fefo()->get()
                ->first(fn (StockBatch $b) => ! $b->isExpired() && $service->freeQuantity($b, $dispatch->id) >= $qty) : null;
            if ($batch) {
                $service->addLine($dispatch, $batch, $qty, $officer);
            }
        };

        try {
            // Two days ago: shelter materials to Hillside North, received in full.
            Carbon::setTestNow(now()->subDays(2)->setTime(8, 0));
            $d1 = $service->plan(['warehouse_id' => $main->id, 'destination_block_id' => $block('B-01'), 'destination_point' => 'Hillside North community centre', 'planned_for' => now()->toDateString(), 'vehicle_id' => $pickup->id], $officer);
            $add($d1, $main, 'TARP', 30);
            $add($d1, $main, 'BAMBOO', 120);
            $add($d1, $main, 'ROPE', 20);
            Carbon::setTestNow(now()->setTime(9, 15));
            $service->depart($d1->fresh(), $officer, 'Loaded at bay 2.');
            Carbon::setTestNow(now()->setTime(10, 5));
            $service->track($d1->fresh(), DispatchStatus::Arrived, $field, 'Unloading at the community centre.', 'B-01');
            Carbon::setTestNow(now()->setTime(10, 40));
            $service->confirmReceipt($d1->fresh(), $d1->lines()->pluck('quantity', 'id')->map(fn ($q) => (float) $q)->all(), 'Rahim (block leader)', $field, 'Counted with the block committee.');

            // Yesterday: food to Riverside, one bag of rice short.
            Carbon::setTestNow(now()->addDay()->setTime(7, 30));
            $d2 = $service->plan(['warehouse_id' => $main->id, 'destination_block_id' => $block('B-03'), 'destination_point' => 'DP-2 Riverside', 'planned_for' => now()->toDateString(), 'vehicle_id' => $truck->id, 'notes' => 'Top-up for the second distribution day.'], $officer);
            $add($d2, $main, 'RICE', 600);
            $add($d2, $main, 'LENTIL', 80);
            $add($d2, $main, 'OIL', 60);
            Carbon::setTestNow(now()->setTime(8, 10));
            $service->depart($d2->fresh(), $officer, 'Seal no. 4471.');
            Carbon::setTestNow(now()->setTime(8, 50));
            $service->track($d2->fresh(), DispatchStatus::InTransit, $officer, 'Slow traffic at the market road.', 'Balukhali junction');
            Carbon::setTestNow(now()->setTime(9, 35));
            $service->track($d2->fresh(), DispatchStatus::Arrived, $field, null, 'DP-2 Riverside');
            Carbon::setTestNow(now()->setTime(10, 0));
            $received = $d2->lines()->with('item')->get()->mapWithKeys(fn ($l) => [$l->id => $l->item->code === 'RICE' ? (float) $l->quantity - 25 : (float) $l->quantity])->all();
            $riceLine = $d2->lines()->whereHas('item', fn ($q) => $q->where('code', 'RICE'))->value('id');
            $service->confirmReceipt($d2->fresh(), $received, 'Salma Akter (DP-2 lead)', $field, 'One 25 kg bag torn during loading.', $riceLine ? [$riceLine => '1 bag torn'] : []);
        } finally {
            Carbon::setTestNow();
        }

        // Today: hygiene items to Upper Ridge, currently on the road.
        $d3 = $service->plan(['warehouse_id' => $hub->id, 'destination_block_id' => $block('B-06'), 'destination_point' => 'Upper Ridge learning centre', 'planned_for' => now()->toDateString(), 'vehicle_id' => $tomtom->id], $officer);
        $add($d3, $hub, 'SOAP', 400);
        $add($d3, $hub, 'HYG-KIT', 60);
        if ($d3->lines()->exists()) {
            $service->depart($d3->fresh(), $officer);
            $service->track($d3->fresh(), DispatchStatus::InTransit, $officer, 'Waiting for water to recede at the bridge.', 'Lower Valley bridge');
        }

        // Tomorrow: planned, not yet loaded on a vehicle.
        $d4 = $service->plan(['warehouse_id' => $main->id, 'destination_block_id' => $block('B-02'), 'destination_point' => 'Hillside South mosque yard', 'planned_for' => now()->addDay()->toDateString()], $officer);
        $add($d4, $main, 'RICE', 400);
        $add($d4, $main, 'SALT', 40);
    }
}
