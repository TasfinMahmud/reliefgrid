<?php

namespace Database\Seeders\Features;

use App\Models\AssistanceCycle;
use App\Models\Block;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Feature 16 – vendors, an issued voucher programme with redemptions, one
 * settled claim, one claim with a discrepancy and unclaimed redemptions.
 */
class Feature16VoucherSeeder extends Seeder
{
    public function run(): void
    {
        if (Vendor::count() > 0) {
            return;
        }
        $cycle = AssistanceCycle::active()->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        $admin = User::where('email', 'admin@reliefgrid.test')->first();
        $field = User::where('email', 'field@reliefgrid.test')->first();
        if (! $cycle || ! $coordinator || ! $admin || ! $field) {
            return;
        }
        $block = fn (string $code) => Block::where('code', $code)->value('id');

        $rahman = Vendor::create(['code' => 'VND-01', 'name' => 'Rahman General Store', 'owner_name' => 'Mohammad Rahman', 'phone' => '01712-300400', 'block_id' => $block('B-04'), 'is_active' => true]);
        $nur = Vendor::create(['code' => 'VND-02', 'name' => 'Nur Fresh Vegetables', 'owner_name' => 'Nur Begum', 'phone' => '01815-202020', 'block_id' => $block('B-03'), 'is_active' => true]);
        $hill = Vendor::create(['code' => 'VND-03', 'name' => 'Hillside Fish & Eggs', 'owner_name' => 'Alamgir Hossain', 'phone' => '01911-777888', 'block_id' => $block('B-01'), 'is_active' => true]);
        Vendor::create(['code' => 'VND-04', 'name' => 'Valley Mart', 'owner_name' => 'Jahid Hasan', 'block_id' => $block('B-05'), 'is_active' => false, 'notes' => 'Suspended after a price-gouging complaint.']);

        $service = app(VoucherService::class);
        try {
            Carbon::setTestNow(now()->subDays(6)->setTime(10, 0));
            $programme = $service->createProgramme([
                'name' => 'November fresh-food voucher', 'assistance_cycle_id' => $cycle->id,
                'base_value' => 300, 'per_member_value' => 150, 'max_value' => 1500,
                'valid_from' => now()->toDateString(), 'valid_until' => now()->addDays(25)->toDateString(),
                'notes' => 'Complements the in-kind food basket with fresh vegetables, fish and eggs.',
            ], $coordinator);
            $service->issue($programme, $admin);

            $vouchers = Voucher::where('voucher_programme_id', $programme->id)->with('household.activeToken')->orderBy('id')->get();
            $plan = [
                // [voucher index, vendor, amount, days after issue]
                [0, $rahman, 400, 1], [1, $rahman, 450, 1], [2, $nur, 300, 1], [3, $rahman, 600, 2],
                [0, $nur, 200, 2], [4, $hill, 350, 2], [5, $rahman, 500, 3], [6, $nur, 250, 3],
                [2, $hill, 150, 4], [7, $hill, 450, 4], [8, $nur, 300, 5], [9, $rahman, 300, 5],
            ];
            foreach ($plan as [$index, $vendor, $amount, $day]) {
                $voucher = $vouchers[$index] ?? null;
                if (! $voucher) {
                    continue;
                }
                Carbon::setTestNow($programme->issued_at->copy()->addDays($day)->setTime(9 + $index % 7, 10 * ($index % 5)));
                $amount = min($amount, $voucher->fresh()->balance());
                if ($amount > 0) {
                    $service->redeem($voucher->code, $vendor, $amount, $field, $index % 3 === 0 ? $voucher->household->activeToken?->token_uid : null);
                }
            }

            // Rahman's first invoice matches exactly and has been paid.
            Carbon::setTestNow($programme->issued_at->copy()->addDays(3)->setTime(17, 0));
            $first = $service->submitClaim(['vendor_id' => $rahman->id, 'period_to' => now()->toDateString(), 'claimed_amount' => $service->unclaimedFor($rahman, null, now()->toDateString())['total'], 'invoice_reference' => 'RGS-1101'], $field);
            Carbon::setTestNow(now()->addDay()->setTime(11, 0));
            $service->settle($first, 'bKash TXN 9KD2M41', $coordinator);

            // Nur's invoice is higher than what was scanned: raised for review.
            Carbon::setTestNow($programme->issued_at->copy()->addDays(5)->setTime(17, 30));
            $total = $service->unclaimedFor($nur, null, now()->toDateString())['total'];
            $service->submitClaim(['vendor_id' => $nur->id, 'period_to' => now()->toDateString(), 'claimed_amount' => $total + 180, 'invoice_reference' => 'NFV-07'], $field);
        } finally {
            Carbon::setTestNow();
        }
    }
}
