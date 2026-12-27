<?php

namespace Database\Seeders\Features;

use App\Enums\AccessFlagStatus;
use App\Models\DataAccessFlag;
use App\Models\DataAccessLog;
use App\Models\User;
use App\Services\AccessReviewService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 19 – a week of access-log rows for the demo users: the normal daily pattern, plus one
 * bulk-browsing hour, one night-time session, one day heavy on sensitive cases and one export,
 * then the review run so the flags exist (one already justified).
 */
class Feature19AccessSeeder extends Seeder
{
    public function run(): void
    {
        if (DataAccessLog::count() > 0) {
            return;
        }
        $users = [
            'admin' => User::where('email', 'admin@reliefgrid.test')->first(),
            'coordinator' => User::where('email', 'coordinator@reliefgrid.test')->first(),
            'field' => User::where('email', 'field@reliefgrid.test')->first(),
            'warehouse' => User::where('email', 'warehouse@reliefgrid.test')->first(),
            'assessor' => User::where('email', 'assessor@reliefgrid.test')->first(),
        ];
        if (in_array(null, $users, true)) {
            return;
        }
        $households = $this->records('households', 'HH-%06d', 40);
        $grievances = $this->records('grievances', 'GRV-%05d', 6);
        $intakes = $this->records('complaint_intakes', 'CI-%05d', 6);
        $repairs = $this->records('shelter_repair_requests', 'SR-%05d', 4);
        $rows = [];
        $add = function (User $user, string $route, ?string $type, array $record, \DateTimeInterface $at, ?string $ip = null) use (&$rows) {
            $config = config('access.logged_routes')[$route];
            $rows[] = ['user_id' => $user->id, 'route' => $route, 'action' => $config['label'], 'subject_type' => $type, 'subject_id' => $record[0], 'subject_label' => $record[1],
                'sensitive' => (bool) ($config['sensitive'] ?? false), 'export' => (bool) ($config['export'] ?? false), 'ip' => $ip ?? '10.20.'.$user->id.'.14', 'accessed_at' => $at, 'created_at' => $at];
        };

        // The normal week: the field officer opens a handful of households each working day, the
        // assessor the repair requests, the coordinator a couple of cases.
        for ($d = 7; $d >= 0; $d--) {
            $day = now()->subDays($d);
            foreach (range(0, 4) as $n) {
                $add($users['field'], $n % 3 === 2 ? 'households.edit' : 'households.show', 'Household', $households[($d * 5 + $n) % count($households)], $day->copy()->setTime(9 + $n, 10 + $d * 3));
            }
            foreach (range(0, 1) as $n) {
                $add($users['assessor'], 'repairs.show', 'ShelterRepairRequest', $repairs[($d + $n) % count($repairs)], $day->copy()->setTime(11 + $n * 3, 25));
            }
            $add($users['coordinator'], 'grievances.show', 'Grievance', $grievances[$d % count($grievances)], $day->copy()->setTime(15, 5 + $d));
            $add($users['coordinator'], 'referrals.show', 'Referral', [1 + $d % 2, sprintf('REF-%05d', 1 + $d % 2)], $day->copy()->setTime(15, 40));
        }

        // Bulk browsing: the warehouse officer pages through 28 households in forty minutes, two days ago.
        $bulkDay = now()->subDays(2)->setTime(14, 5);
        foreach (array_slice($households, 0, 28) as $i => $record) {
            $add($users['warehouse'], 'households.show', 'Household', $record, $bulkDay->copy()->addSeconds($i * 85), '10.20.'.$users['warehouse']->id.'.14');
        }

        // Off-hours: the assessor opens three households and a repair around midnight, three days ago.
        $night = now()->subDays(3)->setTime(23, 12);
        foreach (array_slice($households, 30, 3) as $i => $record) {
            $add($users['assessor'], 'households.show', 'Household', $record, $night->copy()->addMinutes($i * 9), '103.98.12.7');
        }
        $add($users['assessor'], 'repairs.show', 'ShelterRepairRequest', $repairs[0], $night->copy()->addMinutes(31), '103.98.12.7');

        // Sensitive volume: the coordinator works through seven protection and complaint cases, four days ago.
        $caseDay = now()->subDays(4)->setTime(10, 0);
        foreach (array_slice($grievances, 0, 4) as $i => $record) {
            $add($users['coordinator'], 'grievances.show', 'Grievance', $record, $caseDay->copy()->addMinutes($i * 12));
        }
        foreach (array_slice($intakes, 0, 3) as $i => $record) {
            $add($users['coordinator'], 'triage.show', 'ComplaintIntake', $record, $caseDay->copy()->addMinutes(60 + $i * 10));
        }

        // Export: the admin downloaded the log yesterday.
        $add($users['admin'], 'access.log.export', null, [null, null], now()->subDay()->setTime(16, 42));

        foreach (array_chunk($rows, 200) as $chunk) {
            DataAccessLog::insert($chunk);
        }

        app(AccessReviewService::class)->review(now()->subDays(8)->startOfDay(), now());

        $sensitive = DataAccessFlag::where('rule', 'sensitive_volume')->first();
        if ($sensitive) {
            $sensitive->update(['status' => AccessFlagStatus::Justified, 'reviewed_by' => $users['admin']->id, 'reviewed_at' => now()->subDays(3)->setTime(9, 30), 'review_note' => 'Weekly case review with the protection focal point; all seven cases were on the agenda.']);
        }
    }

    /** [id, code] pairs from the table when it exists, otherwise plausible stand-ins. */
    private function records(string $table, string $format, int $min): array
    {
        $rows = Schema::hasTable($table) ? \DB::table($table)->orderBy('id')->limit(60)->get(['id', 'code'])->map(fn ($r) => [$r->id, $r->code])->all() : [];
        for ($n = count($rows) + 1; count($rows) < $min; $n++) {
            $rows[] = [$n, sprintf($format, $n)];
        }

        return $rows;
    }
}
