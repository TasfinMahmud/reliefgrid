<?php

namespace Database\Seeders\Features;

use App\Models\ComplaintIntake;
use App\Models\Grievance;
use App\Models\User;
use App\Services\ComplaintTriageService;
use App\Services\GrievanceService;
use Illuminate\Database\Seeder;

/**
 * Feature 10 – a day of complaints in Bangla, English and romanised Bangla from
 * SMS, the hotline and the help desk: some still to triage (one critical safety
 * case, one repeat), one reviewed with a correction, one converted into a
 * Feature 11 grievance and one dismissed.
 */
class Feature10TriageSeeder extends Seeder
{
    public function run(): void
    {
        if (ComplaintIntake::count() > 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        if (! $field || ! $coordinator) {
            return;
        }
        // Converted complaints become Feature 11 grievances; seed that feature first when present.
        if (class_exists(Feature11GrievanceSeeder::class) && class_exists(Grievance::class) && Grievance::count() === 0) {
            $this->call(Feature11GrievanceSeeder::class);
        }
        $triage = app(ComplaintTriageService::class);

        $items = [
            ['channel' => 'sms', 'sender' => '01711000301', 'raw_text' => 'গত সপ্তাহে চাল পাইনি, আমার নাম তালিকায় নেই। B-03 Riverside।', 'received_at' => now()->subHours(30)],
            ['channel' => 'sms', 'sender' => '01711000302', 'raw_text' => 'Volunteer at the Market Road counter asked 200 taka to give the card.', 'received_at' => now()->subHours(26)],
            ['channel' => 'hotline', 'sender' => null, 'raw_text' => 'পানির কল তিন দিন ধরে নষ্ট, Lower Valley ব্লকে কেউ ঠিক করতে আসেনি।', 'received_at' => now()->subHours(22)],
            ['channel' => 'help_desk', 'sender' => null, 'raw_text' => 'The rice bag we received this week was 10 kg short and part of it was rotten.', 'received_at' => now()->subHours(20)],
            ['channel' => 'sms', 'sender' => '01711000305', 'raw_text' => 'Rat e B-01 e alo nai, meyera latrine e jete bhoy pay. Gotokal ekjon ke mardhor kora hoyeche.', 'received_at' => now()->subHours(9)],
            ['channel' => 'sms', 'sender' => '01711000301', 'raw_text' => 'আবার বলছি, আমার নাম তালিকায় নেই, চাল পাইনি। কেউ উত্তর দেয়নি।', 'received_at' => now()->subHours(6)],
            ['channel' => 'complaint_box', 'sender' => null, 'raw_text' => 'বয়স্কদের জন্য আলাদা লাইন হলে ভালো হয়, ধন্যবাদ।', 'received_at' => now()->subHours(5)],
            ['channel' => 'hotline', 'sender' => '01711000308', 'raw_text' => 'Our shelter roof is leaking since the storm, tarpaulin torn, two children sleeping in the rain. Hillside South.', 'received_at' => now()->subHours(4)],
            ['channel' => 'sms', 'sender' => '01711000309', 'raw_text' => 'hello test message please ignore', 'received_at' => now()->subHours(3)],
            ['channel' => 'help_desk', 'sender' => null, 'raw_text' => 'ক্লিনিকে এক সপ্তাহ ধরে ডাক্তার নেই, আমার বাচ্চা অসুস্থ।', 'received_at' => now()->subHours(2)],
        ];
        $intakes = $triage->receiveMany($items, $field);

        // Decisions: the "short rice bag" complaint confirmed and opened as a grievance; the water complaint
        // reviewed with a corrected urgency; the test message dismissed.
        if (class_exists(GrievanceService::class)) {
            $triage->convert($intakes[3], 'assistance', 'normal', $coordinator, ['block_id' => null, 'complainant_name' => null, 'note' => 'Opened from the help-desk slip.']);
        } else {
            $triage->review($intakes[3], 'assistance', 'normal', $coordinator);
        }
        $triage->review($intakes[2], 'services', 'high', $field, 'Three days without water – raised to high.');
        $triage->dismiss($intakes[8], 'Test message from the SMS gateway, not a complaint.', $field);
    }
}
