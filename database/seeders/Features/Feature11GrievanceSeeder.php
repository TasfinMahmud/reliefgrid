<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\Grievance;
use App\Models\Household;
use App\Models\User;
use App\Services\GrievanceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Feature 11 – grievances in every state: closed with a response, responded,
 * in progress, assigned, unassigned, and one that missed its deadline and
 * was escalated automatically.
 */
class Feature11GrievanceSeeder extends Seeder
{
    public function run(): void
    {
        if (Grievance::count() > 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        $assessor = User::where('email', 'assessor@reliefgrid.test')->first();
        $warehouse = User::where('email', 'warehouse@reliefgrid.test')->first();
        if (! $field || ! $coordinator || ! $assessor || ! $warehouse) {
            return;
        }
        $household = fn (int $n) => Household::orderBy('id')->skip($n)->first();
        $block = fn (string $code) => Block::where('code', $code)->value('id');
        $service = app(GrievanceService::class);
        $today = now()->copy();

        try {
            // 1. Closed: short ration, answered and closed within the deadline.
            Carbon::setTestNow($today->copy()->subDays(9)->setTime(10, 20));
            $g = $service->receive(['channel' => 'help_desk', 'language' => 'rhg', 'category' => 'assistance', 'urgency' => 'high',
                'subject' => 'Rice ration short by 6 kg', 'description' => 'Family of 3 received 30 kg of rice instead of 36 kg at DP-1.',
                'household_id' => $household(1)?->id, 'complainant_name' => $household(1)?->head_name], $field);
            $service->assign($g, $warehouse, $coordinator, 'Please check the scale at DP-1.');
            Carbon::setTestNow(now()->addHours(20));
            $service->recordAction($g, 'Checked the counter scale at DP-1: it weighed 1.2 kg light per 6 kg bag. Scale replaced.', $warehouse);
            Carbon::setTestNow(now()->addHours(18));
            $service->recordResponse($g, ['response_text' => 'The scale was faulty and has been replaced. The missing 6 kg will be handed over at the next session.', 'response_channel' => 'in_person'], $warehouse);
            Carbon::setTestNow(now()->addDays(2));
            $service->close($g, $coordinator, 'Complainant confirmed receipt of the missing rice.');

            // 2. Responded, waiting to be closed: exclusion from the cycle.
            Carbon::setTestNow($today->copy()->subDays(4)->setTime(11, 0));
            $g = $service->receive(['channel' => 'hotline', 'language' => 'bn', 'category' => 'exclusion', 'urgency' => 'normal',
                'subject' => 'Newly arrived family not on the distribution list', 'description' => 'Family registered last week was told at the counter that they are not entitled.',
                'block_id' => $block('B-05'), 'complainant_name' => 'Rashida Begum', 'complainant_contact' => '01811-445566'], $field);
            $service->assign($g, $field, $coordinator);
            Carbon::setTestNow(now()->addDay());
            $service->recordAction($g, 'Verified: household registered after the November cycle was activated, so no entitlement was generated.', $field);
            Carbon::setTestNow(now()->addHours(5));
            $service->recordResponse($g, ['response_text' => 'You registered after the November list was fixed. You are included in the December cycle; collection date will be announced by SMS.', 'response_channel' => 'phone'], $field);

            // 3. Escalated: a critical safety complaint nobody acted on within 24 hours.
            Carbon::setTestNow($today->copy()->subHours(30));
            $g = $service->receive(['channel' => 'field_visit', 'language' => 'rhg', 'category' => 'safety', 'urgency' => 'critical',
                'subject' => 'Latrine block without lights – women afraid at night', 'description' => 'Women in Riverside report that the latrine block has had no working lights for a week.',
                'block_id' => $block('B-03'), 'anonymous' => true], $field);
            $service->assign($g, $assessor, $coordinator, 'Check the solar lights.');
        } finally {
            Carbon::setTestNow();
        }
        // Its 24-hour deadline has passed: the scheduled check escalates it to a coordinator.
        $service->escalateOverdue();

        // 4. In progress: shelter leak.
        $g = $service->receive(['channel' => 'help_desk', 'language' => 'bn', 'category' => 'shelter', 'urgency' => 'high', 'received_at' => now()->subHours(30)->toDateTimeString(),
            'subject' => 'Roof still leaking after repair', 'description' => 'The tarpaulin fixed last week is leaking again at the joint.', 'household_id' => $household(5)?->id, 'complainant_name' => $household(5)?->head_name], $field);
        $service->assign($g, $assessor, $coordinator);
        $service->recordAction($g, 'Visit planned for tomorrow morning with a new tarpaulin.', $assessor);

        // 5. Assigned, not started.
        $g = $service->receive(['channel' => 'community_meeting', 'language' => 'rhg', 'category' => 'services', 'urgency' => 'normal', 'received_at' => now()->subHours(8)->toDateTimeString(),
            'subject' => 'Water point in Upper Ridge opens late', 'description' => 'Residents say the tap stand opens at 9 am, after people leave for work.', 'block_id' => $block('B-06')], $field);
        $service->assign($g, $field, $coordinator);

        // 6. Staff conduct: restricted visibility, unassigned.
        $service->receive(['channel' => 'complaint_box', 'language' => 'bn', 'category' => 'staff_conduct', 'urgency' => 'high', 'received_at' => now()->subHours(3)->toDateTimeString(),
            'subject' => 'Volunteer asked for money to skip the queue', 'description' => 'Note in the complaint box: a volunteer at DP-1 asked for 100 taka to serve a family first.',
            'block_id' => $block('B-04'), 'anonymous' => true], $coordinator);

        // 7. Low urgency feedback, open.
        $service->receive(['channel' => 'sms', 'language' => 'en', 'category' => 'feedback', 'urgency' => 'low',
            'subject' => 'Suggestion: separate queue for elderly people', 'description' => 'Could DP-1 have a separate line for elderly and disabled people?',
            'household_id' => $household(10)?->id, 'complainant_name' => $household(10)?->head_name], $field);
    }
}
