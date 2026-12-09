<?php

namespace Database\Seeders\Features;

use App\Models\Grievance;
use App\Models\Household;
use App\Models\PartnerService;
use App\Models\Referral;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Database\Seeder;

/**
 * Feature 9 – referrals in every state: one overdue, one accepted with an appointment,
 * one in service, one completed, one declined, and one confidential protection case
 * linked to a Feature 11 grievance. Needs the Feature 8 services.
 */
class Feature09ReferralSeeder extends Seeder
{
    public function run(): void
    {
        if (Referral::count() > 0 || PartnerService::count() === 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        $assessor = User::where('email', 'assessor@reliefgrid.test')->first();
        if (! $field || ! $coordinator) {
            return;
        }
        // The protection referral links to a Feature 11 grievance; seed those first when the feature is present.
        if (class_exists(Feature11GrievanceSeeder::class) && class_exists(Grievance::class) && Grievance::count() === 0) {
            $this->call(Feature11GrievanceSeeder::class);
        }
        $service = app(ReferralService::class);
        $byCategory = fn (string $category) => PartnerService::active()->where('category', $category)->orderBy('id')->first();
        $households = Household::active()->with('block')->orderBy('id')->get();
        $hh = fn (int $i) => $households[$i] ?? $households->first();

        // 1. Routine nutrition referral, nine days old and still unanswered → overdue.
        if ($nutrition = $byCategory('nutrition')) {
            $service->create(['partner_service_id' => $nutrition->id, 'household_id' => $hh(5)->id, 'person_name' => 'Child of '.$hh(5)->head_name, 'person_age' => 3, 'person_sex' => 'female',
                'contact' => $hh(5)->phone, 'urgency' => 'routine', 'reason' => 'MUAC 11.2 cm at the block screening; mother reports poor appetite for two weeks.',
                'consent_given' => true, 'referred_at' => now()->subDays(9)], $field);
        }
        // 2. Urgent health referral, accepted with an appointment.
        if ($health = $byCategory('health')) {
            $r = $service->create(['partner_service_id' => $health->id, 'household_id' => $hh(8)->id, 'person_name' => $hh(8)->head_name, 'person_age' => $hh(8)->head_age, 'person_sex' => $hh(8)->head_sex,
                'contact' => $hh(8)->phone, 'urgency' => 'urgent', 'reason' => 'Persistent cough and weight loss for a month; needs TB screening.',
                'consent_given' => true, 'referred_at' => now()->subDays(2)], $field);
            $service->decide($r, true, 'Appointment booked for tomorrow 10:00 at the health post, room 1.', $coordinator);
        }
        // 3. Legal aid referral, in service.
        if ($legal = $byCategory('legal')) {
            $r = $service->create(['partner_service_id' => $legal->id, 'household_id' => $hh(12)->id, 'person_name' => $hh(12)->head_name, 'person_age' => $hh(12)->head_age,
                'contact' => $hh(12)->phone, 'urgency' => 'routine', 'reason' => 'Lost family registration documents in the October fire; needs replacement and family reunification support.',
                'consent_given' => true, 'referred_at' => now()->subDays(6)], $field);
            $service->decide($r, true, 'Intake done at the legal desk.', $field);
            $service->start($r, 'First session held; documents list prepared.', $field);
        }
        // 4. Psychosocial referral, completed.
        if ($psychosocial = $byCategory('psychosocial')) {
            $r = $service->create(['partner_service_id' => $psychosocial->id, 'household_id' => $hh(1)->id, 'person_name' => $hh(1)->head_name, 'person_age' => $hh(1)->head_age, 'person_sex' => $hh(1)->head_sex,
                'contact' => $hh(1)->phone, 'urgency' => 'routine', 'reason' => 'Reported sleeplessness and anxiety after the landslide alert; asked for someone to talk to.',
                'consent_given' => true, 'referred_at' => now()->subDays(12)], $field);
            $service->decide($r, true, 'Accepted; group session on Thursday.', $coordinator);
            $service->start($r, 'Attended the first group session.', $field);
            $service->complete($r, 'Completed four sessions; coping well, told she can come back any time.', $field);
        }
        // 5. Livelihoods referral declined (service full this month).
        if ($livelihoods = $byCategory('livelihoods')) {
            $r = $service->create(['partner_service_id' => $livelihoods->id, 'household_id' => $hh(20)->id, 'person_name' => $hh(20)->head_name, 'person_age' => $hh(20)->head_age,
                'contact' => $hh(20)->phone, 'urgency' => 'routine', 'reason' => 'Wants to join the tailoring course; household has no income since the father left.',
                'consent_given' => true, 'referred_at' => now()->subDays(4)], $assessor ?? $field);
            $service->decide($r, false, 'Cohort full until January; will be contacted for the next intake.', $coordinator);
        }
        // 6. Confidential protection referral from the safety grievance (Feature 11), emergency.
        if (($protection = $byCategory('protection')) && class_exists(Grievance::class)) {
            $grievance = Grievance::where('category', 'safety')->first();
            $service->create(['partner_service_id' => $protection->id, 'household_id' => null, 'block_id' => $grievance?->block_id ?? $hh(0)->block_id, 'grievance_id' => $grievance?->id,
                'person_name' => 'Woman reported by block volunteer', 'person_sex' => 'female', 'urgency' => 'emergency',
                'reason' => 'Safety concern reported through the complaint desk; needs a protection case worker today. Details in the grievance.',
                'consent_given' => true, 'referred_at' => now()->subHours(3)], $coordinator);
        }
    }
}
