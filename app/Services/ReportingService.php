<?php

namespace App\Services;

use App\Models\Block;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 20 – Coordination and donor dashboards.
 *
 * One place that reads every feature's tables and turns them into programme indicators for a period
 * (and optionally one block). Every feature is optional: a section only appears when its tables exist,
 * so the report works on any subset of the twenty features. Nothing here names a person.
 */
class ReportingService
{
    /** @var array<string,bool>|null the tables that exist, read once per report */
    private ?array $tables = null;

    // ------------------------------------------------------------------
    // Periods
    // ------------------------------------------------------------------

    /** @return array{preset:string, from:Carbon, to:Carbon, label:string} */
    public function period(?string $preset, ?string $from = null, ?string $to = null): array
    {
        $presets = config('reporting.periods');
        $preset = isset($presets[$preset]) ? $preset : config('reporting.default_period');
        $today = now()->startOfDay();
        [$start, $end] = match ($preset) {
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [$today->copy()->subDays(89), $today->copy()],
            'year' => [$today->copy()->subMonthsNoOverflow(12)->addDay(), $today->copy()],
            'all' => [Carbon::create(2000, 1, 1), $today->copy()],
            'custom' => [$from ? Carbon::parse($from)->startOfDay() : $today->copy()->startOfMonth(), $to ? Carbon::parse($to)->startOfDay() : $today->copy()],
            default => [$today->copy()->startOfMonth(), $today->copy()],
        };
        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }
        $label = $preset === 'all' ? 'Since the start' : ($preset === 'this_month' || $preset === 'last_month' ? $start->format('F Y') : $start->format('d M Y').' – '.$end->format('d M Y'));

        return ['preset' => $preset, 'from' => $start->startOfDay(), 'to' => $end->endOfDay(), 'label' => $label];
    }

    // ------------------------------------------------------------------
    // Indicators
    // ------------------------------------------------------------------

    /**
     * Indicator sections for the period. Each section: key, title, features, indicators[]
     * with key, label, value, format (int|decimal|pct|money), unit, note.
     *
     * @return Collection<int, array<string,mixed>>
     */
    public function indicators(Carbon $from, Carbon $to, ?int $blockId = null): Collection
    {
        return collect(self::SECTIONS)->map(fn (string $key) => $this->section($key, $from, $to, $blockId))->filter()->values();
    }

    /**
     * The six figures shown first. Pass the sections when the whole report has been computed anyway;
     * otherwise only the sections that hold these figures are computed (the dashboard).
     */
    public function headline(Carbon $from, Carbon $to, ?int $blockId = null, ?Collection $sections = null): Collection
    {
        $wanted = ['households.active', 'households.people', 'assistance.handovers', 'assistance.reached', 'vouchers.redeemed_value', 'shelter.completed', 'accountability.received', 'fuel.active', 'reforestation.planted'];
        $computed = $sections?->keyBy('key');
        $found = collect();
        foreach (collect($wanted)->map(fn (string $k) => strtok($k, '.'))->unique() as $key) {
            $section = $computed ? $computed->get($key) : $this->section($key, $from, $to, $blockId);
            foreach ($section['indicators'] ?? [] as $indicator) {
                if (in_array($indicator['key'], $wanted, true)) {
                    $found->put($indicator['key'], $indicator + ['section' => $section['title']]);
                }
            }
            if ($found->count() >= 6) {
                break;
            }
        }

        return collect($wanted)->map(fn ($k) => $found->get($k))->filter()->take(6)->values();
    }

    private const SECTIONS = ['households', 'assistance', 'vouchers', 'supply', 'shelter', 'preparedness', 'accountability', 'referrals', 'fuel', 'reforestation', 'privacy'];

    /** One section of the report, or null when its feature is not installed or has nothing to show. */
    private function section(string $key, Carbon $from, Carbon $to, ?int $blockId): ?array
    {
        $builder = match ($key) {
            'households' => $this->householdIndicators(...), 'assistance' => $this->assistanceIndicators(...), 'vouchers' => $this->voucherIndicators(...),
            'supply' => $this->supplyIndicators(...), 'shelter' => $this->shelterIndicators(...), 'preparedness' => $this->preparednessIndicators(...),
            'accountability' => $this->accountabilityIndicators(...), 'referrals' => $this->referralIndicators(...), 'fuel' => $this->fuelIndicators(...),
            'reforestation' => $this->reforestationIndicators(...), 'privacy' => $this->privacyIndicators(...),
        };
        $section = $builder($from, $to, $blockId);

        return $section && count($section['indicators']) ? ['key' => $key] + $section : null;
    }

    /** Key figures per block for the period. */
    public function byBlock(Carbon $from, Carbon $to): Collection
    {
        $columns = $this->blockColumns();
        $values = [];
        foreach ($columns as $key => $column) {
            $values[$key] = $column['per_block']($from, $to);          // one grouped query per column, whatever the number of blocks
        }

        return Block::orderBy('code')->get()->map(function (Block $block) use ($columns, $values) {
            $row = ['block' => $block, 'values' => []];
            foreach ($columns as $key => $column) {
                $value = $values[$key][$block->id] ?? null;
                $row['values'][$key] = match ($column['format'] ?? 'int') {
                    'text' => ucfirst((string) ($value ?? '—')),
                    'money' => (float) $value,
                    default => (int) $value,
                };
            }

            return $row;
        });
    }

    /**
     * The columns of the block table. `per_block` returns the value of every block that has one, keyed by block id.
     *
     * @return array<string, array{label:string, per_block:callable, format?:string}>
     */
    public function blockColumns(): array
    {
        $columns = [];
        if ($this->has('households')) {
            $columns['households'] = ['label' => 'Active households', 'per_block' => fn ($f, $t) => $this->perBlock(DB::table('households')->where('status', 'active'), 'households.block_id', 'count(*)')];
            $columns['people'] = ['label' => 'People', 'per_block' => fn ($f, $t) => $this->perBlock(DB::table('households')->where('status', 'active'), 'households.block_id', 'sum(household_size)')];
        }
        if ($this->has('distribution_issuances')) {
            $columns['handovers'] = ['label' => 'Handovers', 'per_block' => fn ($f, $t) => $this->perBlock(
                $this->between(DB::table('distribution_issuances')->join('households', 'households.id', '=', 'distribution_issuances.household_id'), 'distribution_issuances.issued_at', $f, $t), 'households.block_id', 'count(*)')];
        }
        if ($this->has('vouchers')) {
            $columns['voucher_value'] = ['label' => 'Vouchers redeemed (BDT)', 'format' => 'money', 'per_block' => fn ($f, $t) => $this->perBlock(
                $this->between(DB::table('voucher_redemptions')->join('vouchers', 'vouchers.id', '=', 'voucher_redemptions.voucher_id')->join('households', 'households.id', '=', 'vouchers.household_id'), 'voucher_redemptions.redeemed_at', $f, $t),
                'households.block_id', 'sum(voucher_redemptions.amount)')];
        }
        if ($this->has('shelter_repair_requests')) {
            $columns['repairs'] = ['label' => 'Repairs completed', 'per_block' => fn ($f, $t) => $this->perBlock($this->between(DB::table('shelter_repair_requests'), 'completed_at', $f, $t), 'shelter_repair_requests.block_id', 'count(*)')];
        }
        if ($this->has('grievances')) {
            $columns['grievances'] = ['label' => 'Grievances received', 'per_block' => fn ($f, $t) => $this->perBlock($this->between(DB::table('grievances'), 'received_at', $f, $t), 'grievances.block_id', 'count(*)')];
        }
        if ($this->has('fuel_enrolments')) {
            $columns['lpg'] = ['label' => 'LPG households', 'per_block' => fn ($f, $t) => $this->perBlock(DB::table('fuel_enrolments')->where('status', 'active'), 'fuel_enrolments.block_id', 'count(*)')];
        }
        if ($this->has('planting_records')) {
            $columns['seedlings'] = ['label' => 'Seedlings planted', 'per_block' => fn ($f, $t) => $this->perBlock(
                $this->between(DB::table('planting_records')->join('reforestation_plots', 'reforestation_plots.id', '=', 'planting_records.reforestation_plot_id'), 'planting_records.planted_on', $f, $t),
                'reforestation_plots.block_id', 'sum(planting_records.seedlings)')];
        }
        if ($this->has('block_risk_scores')) {
            $columns['risk'] = ['label' => 'Risk tier', 'format' => 'text', 'per_block' => fn ($f, $t) => DB::table('block_risk_scores')
                ->whereIn('id', DB::table('block_risk_scores')->selectRaw('max(id)')->groupBy('block_id'))->pluck('tier', 'block_id')->all()];
        }

        return $columns;
    }

    /**
     * One aggregate per block in a single query. The column and aggregate are fixed strings from this class, never input.
     *
     * @return array<int, int|float|string>
     */
    private function perBlock(Builder $query, string $blockColumn, string $aggregate): array
    {
        return $query->whereNotNull($blockColumn)->groupBy($blockColumn)->selectRaw("{$blockColumn} as block_id, {$aggregate} as value")->pluck('value', 'block_id')->all();
    }

    // ------------------------------------------------------------------
    // Sections (each guarded by the tables it reads)
    // ------------------------------------------------------------------

    private function householdIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('households')) {
            return null;
        }
        $i = [
            $this->ind('households.active', 'Active households', $this->households($b)->where('status', 'active')->count(), note: 'registered and not deactivated'),
            $this->ind('households.people', 'People in active households', (int) $this->households($b)->where('status', 'active')->sum('household_size')),
            $this->ind('households.registered', 'Households registered', $this->between($this->households($b), 'households.created_at', $from, $to)->count(), note: 'in the period'),
            $this->ind('households.deactivated', 'Households deactivated', $this->between($this->households($b), 'households.deactivated_at', $from, $to)->count(), note: 'in the period'),
        ];
        if ($this->has('household_tokens')) {
            $i[] = $this->ind('households.tokens', 'Active QR cards', DB::table('household_tokens')->join('households', 'households.id', '=', 'household_tokens.household_id')->when($b, fn ($q) => $q->where('households.block_id', $b))->where('household_tokens.status', 'active')->count());
        }
        if ($this->has('household_review_flags')) {
            $i[] = $this->ind('households.duplicates', 'Possible duplicates awaiting review', DB::table('household_review_flags')->join('households', 'households.id', '=', 'household_review_flags.household_id')->when($b, fn ($q) => $q->where('households.block_id', $b))->where('household_review_flags.status', 'pending')->count(), note: 'Feature 4');
        }

        return ['title' => 'Registration', 'features' => 'Features 1 and 4', 'indicators' => $i];
    }

    private function assistanceIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('assistance_cycles')) {
            return null;
        }
        $cycles = DB::table('assistance_cycles')->when($b, fn ($q) => $q->whereIn('id', DB::table('assistance_cycle_block')->where('block_id', $b)->select('assistance_cycle_id')));
        $i = [
            $this->ind('assistance.cycles', 'Active assistance cycles', (clone $cycles)->where('status', 'active')->count()),
            $this->ind('assistance.cycles_period', 'Cycles running in the period', (clone $cycles)->where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->where('status', '!=', 'draft')->count()),
        ];
        if ($this->has('entitlements')) {
            $i[] = $this->ind('assistance.entitled', 'Households entitled', DB::table('entitlements')->join('assistance_cycles', 'assistance_cycles.id', '=', 'entitlements.assistance_cycle_id')
                ->when($b, fn ($q) => $q->join('households', 'households.id', '=', 'entitlements.household_id')->where('households.block_id', $b))
                ->where('assistance_cycles.starts_on', '<=', $to->toDateString())->where('assistance_cycles.ends_on', '>=', $from->toDateString())
                ->distinct()->count('entitlements.household_id'), note: 'in cycles running in the period');
        }
        if ($this->has('distribution_issuances')) {
            $handovers = $this->between($this->issuances($b), 'distribution_issuances.issued_at', $from, $to);
            $i[] = $this->ind('assistance.handovers', 'Handovers recorded', (clone $handovers)->count(), note: 'in the period');
            $i[] = $this->ind('assistance.reached', 'Households reached', (clone $handovers)->distinct()->count('distribution_issuances.household_id'), note: 'at least one handover in the period');
            $i[] = $this->ind('assistance.offline', 'Handovers synced from offline counters', (clone $handovers)->where('distribution_issuances.offline', true)->count());
        }
        if ($this->has('distribution_sessions')) {
            $i[] = $this->ind('assistance.sessions', 'Distribution sessions', DB::table('distribution_sessions')->when($b, fn ($q) => $q->join('distribution_points', 'distribution_points.id', '=', 'distribution_sessions.distribution_point_id')->where('distribution_points.block_id', $b))
                ->whereBetween('distribution_sessions.session_date', [$from->toDateString(), $to->toDateString()])->count(), note: 'in the period');
        }
        if ($this->has('distribution_exceptions')) {
            $i[] = $this->ind('assistance.exceptions', 'Distribution exceptions', $this->between(DB::table('distribution_exceptions')->when($b, fn ($q) => $q->join('households', 'households.id', '=', 'distribution_exceptions.household_id')->where('households.block_id', $b)), 'distribution_exceptions.occurred_at', $from, $to)->count(), note: 'card problems, proxies, refusals');
        }

        return ['title' => 'Assistance delivered', 'features' => 'Features 2 and 3', 'indicators' => $i];
    }

    private function voucherIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('vouchers')) {
            return null;
        }
        $issued = $this->between($this->vouchers($b), 'vouchers.issued_at', $from, $to);
        $i = [
            $this->ind('vouchers.issued', 'Vouchers issued', (clone $issued)->count(), note: 'in the period'),
            $this->ind('vouchers.issued_value', 'Value issued', (float) (clone $issued)->sum('vouchers.value'), 'money', 'BDT'),
        ];
        if ($this->has('voucher_redemptions')) {
            $redeemed = $this->between($this->redemptions($b), 'voucher_redemptions.redeemed_at', $from, $to);
            $i[] = $this->ind('vouchers.redemptions', 'Redemptions at vendors', (clone $redeemed)->count());
            $i[] = $this->ind('vouchers.redeemed_value', 'Value redeemed', (float) (clone $redeemed)->sum('voucher_redemptions.amount'), 'money', 'BDT');
        }
        if ($this->has('vendor_claims')) {
            $claims = DB::table('vendor_claims')->when($b, fn ($q) => $q->join('vendors', 'vendors.id', '=', 'vendor_claims.vendor_id')->where('vendors.block_id', $b));
            $i[] = $this->ind('vouchers.settled', 'Vendor claims settled', (float) $this->between(clone $claims, 'vendor_claims.settled_at', $from, $to)->sum('vendor_claims.settled_amount'), 'money', 'BDT');
            $i[] = $this->ind('vouchers.claims_open', 'Vendor claims awaiting settlement', (clone $claims)->whereNotIn('vendor_claims.status', ['settled', 'rejected'])->count());
        }

        return ['title' => 'Vouchers and vendors', 'features' => 'Feature 16', 'indicators' => $i];
    }

    private function supplyIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('stock_movements') && ! $this->has('dispatches')) {
            return null;
        }
        $i = [];
        if ($this->has('stock_movements')) {
            $movements = DB::table('stock_movements')->when($b, fn ($q) => $q->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')->where('warehouses.block_id', $b));
            $i[] = $this->ind('supply.received', 'Stock received', (float) $this->between(clone $movements, 'stock_movements.created_at', $from, $to)->where('stock_movements.type', 'receipt')->sum('stock_movements.quantity'), 'decimal', 'units', 'all items, in their own units');
            $i[] = $this->ind('supply.issued', 'Stock issued', abs((float) $this->between(clone $movements, 'stock_movements.created_at', $from, $to)->where('stock_movements.type', 'issue')->sum('stock_movements.quantity')), 'decimal', 'units', 'handovers, repairs, LPG and other issues');
        }
        if ($this->has('stock_transfers')) {
            $i[] = $this->ind('supply.transfers_pending', 'Transfers awaiting approval', DB::table('stock_transfers')->when($b, fn ($q) => $q->join('warehouses', 'warehouses.id', '=', 'stock_transfers.from_warehouse_id')->where('warehouses.block_id', $b))->where('stock_transfers.status', 'pending')->count());
        }
        if ($this->has('dispatches')) {
            $dispatches = DB::table('dispatches')->when($b, fn ($q) => $q->where('destination_block_id', $b));
            $i[] = $this->ind('supply.delivered', 'Dispatches delivered', $this->between(clone $dispatches, 'delivered_at', $from, $to)->count(), note: 'in the period');
            $i[] = $this->ind('supply.on_road', 'Dispatches on the road', (clone $dispatches)->whereIn('status', ['dispatched', 'in_transit', 'arrived'])->count());
            if ($this->has('dispatch_discrepancies')) {
                $i[] = $this->ind('supply.discrepancies', 'Delivery discrepancies open', DB::table('dispatch_discrepancies')->join('dispatches', 'dispatches.id', '=', 'dispatch_discrepancies.dispatch_id')->when($b, fn ($q) => $q->where('dispatches.destination_block_id', $b))->where('dispatch_discrepancies.status', 'open')->count());
            }
        }

        return ['title' => 'Supply chain', 'features' => 'Features 5 and 7', 'indicators' => $i];
    }

    private function shelterIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('shelter_repair_requests') && ! $this->has('damage_assessments')) {
            return null;
        }
        $i = [];
        if ($this->has('shelter_repair_requests')) {
            $repairs = $this->table('shelter_repair_requests', 'block_id', $b);
            $i[] = $this->ind('shelter.requested', 'Repair requests submitted', $this->between(clone $repairs, 'created_at', $from, $to)->count(), note: 'in the period');
            $i[] = $this->ind('shelter.completed', 'Repairs completed', $this->between(clone $repairs, 'completed_at', $from, $to)->count(), note: 'in the period');
            $i[] = $this->ind('shelter.open', 'Repairs open', (clone $repairs)->whereNotIn('status', ['completed', 'rejected'])->count());
        }
        if ($this->has('damage_assessments')) {
            $graded = $this->between($this->table('damage_assessments', 'block_id', $b), 'finalised_at', $from, $to)->where('status', 'final');
            $i[] = $this->ind('shelter.graded', 'Shelters graded from photos', (clone $graded)->count(), note: 'Feature 13, in the period');
            $i[] = $this->ind('shelter.severe', 'Graded major or destroyed', (clone $graded)->whereIn('grade', ['major', 'destroyed'])->count());
        }

        return ['title' => 'Shelter', 'features' => 'Features 12 and 13', 'indicators' => $i];
    }

    private function preparednessIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('hazard_alerts') && ! $this->has('block_risk_scores')) {
            return null;
        }
        $i = [];
        if ($this->has('hazard_alerts')) {
            $alerts = DB::table('hazard_alerts')->when($b, fn ($q) => $q->whereIn('id', DB::table('block_hazard_alert')->where('block_id', $b)->select('hazard_alert_id')));
            $i[] = $this->ind('preparedness.alerts', 'Hazard alerts issued', $this->between($alerts, 'issued_at', $from, $to)->count(), note: 'in the period');
        }
        if ($this->has('incidents')) {
            $incidents = $this->between($this->table('incidents', 'block_id', $b), 'occurred_at', $from, $to);
            $i[] = $this->ind('preparedness.incidents', 'Incidents reported', (clone $incidents)->count(), note: 'in the period');
            $i[] = $this->ind('preparedness.affected', 'People affected by incidents', (int) (clone $incidents)->sum('people_affected'));
        }
        if ($this->has('evacuation_sites')) {
            $sites = $this->table('evacuation_sites', 'block_id', $b)->where('is_open', true);
            $i[] = $this->ind('preparedness.capacity', 'Evacuation capacity', (int) (clone $sites)->sum('capacity'), 'int', 'people', (clone $sites)->count().' open site(s)');
        }
        if ($this->has('block_risk_scores')) {
            $latest = DB::table('block_risk_scores')->whereIn('id', DB::table('block_risk_scores')->selectRaw('max(id)')->groupBy('block_id'))->when($b, fn ($q) => $q->where('block_id', $b));
            $i[] = $this->ind('preparedness.high_risk', 'Blocks at high or severe risk', (clone $latest)->whereIn('tier', ['high', 'severe'])->count(), note: 'latest Feature 15 score');
        }
        if ($this->has('rainfall_readings')) {
            $rain = $this->table('rainfall_readings', 'block_id', $b)->whereBetween('reading_date', [$from->toDateString(), $to->toDateString()]);
            $blocks = max(1, (clone $rain)->distinct()->count('block_id'));
            $i[] = $this->ind('preparedness.rainfall', 'Rainfall recorded', round((float) (clone $rain)->sum('rainfall_mm') / $blocks, 1), 'decimal', 'mm', 'average per block over the period');
        }

        return ['title' => 'Preparedness and risk', 'features' => 'Features 14 and 15', 'indicators' => $i];
    }

    private function accountabilityIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('grievances') && ! $this->has('complaint_intakes')) {
            return null;
        }
        $i = [];
        if ($this->has('grievances')) {
            $g = $this->table('grievances', 'block_id', $b);
            $responded = $this->between(clone $g, 'response_delivered_at', $from, $to);
            $respondedCount = (clone $responded)->count();
            $onTime = (clone $responded)->whereColumn('response_delivered_at', '<=', 'due_at')->count();
            $i[] = $this->ind('accountability.received', 'Grievances received', $this->between(clone $g, 'received_at', $from, $to)->count(), note: 'in the period');
            $i[] = $this->ind('accountability.closed', 'Grievances closed', $this->between(clone $g, 'closed_at', $from, $to)->count(), note: 'in the period');
            $i[] = $this->ind('accountability.on_time', 'Responses within the deadline', $respondedCount ? round($onTime / $respondedCount * 100, 1) : null, 'pct', '%', $respondedCount.' response(s) delivered in the period');
            $i[] = $this->ind('accountability.overdue', 'Grievances overdue now', (clone $g)->whereIn('status', ['open', 'assigned', 'in_progress'])->where('due_at', '<', now())->count());
            $i[] = $this->ind('accountability.sensitive', 'Sensitive cases received', $this->between(clone $g, 'received_at', $from, $to)->whereIn('urgency', ['critical'])->count(), note: 'critical urgency; details stay in the case files');
        }
        if ($this->has('complaint_intakes')) {
            $intakes = $this->between(DB::table('complaint_intakes')->when($b, fn ($q) => $q->where('suggested_block_id', $b)), 'received_at', $from, $to);
            $i[] = $this->ind('accountability.intakes', 'Complaints logged for triage', (clone $intakes)->count(), note: 'Feature 10, in the period');
            $i[] = $this->ind('accountability.converted', 'Complaints turned into cases', (clone $intakes)->where('status', 'converted')->count());
        }

        return ['title' => 'Accountability', 'features' => 'Features 10 and 11', 'indicators' => $i];
    }

    private function referralIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('referrals') && ! $this->has('partner_services')) {
            return null;
        }
        $i = [];
        if ($this->has('referrals')) {
            $r = $this->between($this->table('referrals', 'block_id', $b), 'referred_at', $from, $to);
            $i[] = $this->ind('referrals.made', 'Referrals made', (clone $r)->count(), note: 'in the period');
            $i[] = $this->ind('referrals.accepted', 'Accepted by the partner', (clone $r)->whereIn('status', ['accepted', 'in_service', 'completed'])->count());
            $i[] = $this->ind('referrals.completed', 'Service completed', (clone $r)->where('status', 'completed')->count());
            $i[] = $this->ind('referrals.pending', 'Awaiting a partner reply now', $this->table('referrals', 'block_id', $b)->where('status', 'pending')->count());
        }
        if ($this->has('partner_services')) {
            $services = DB::table('partner_services')->where('status', 'active')->when($b && $this->has('block_partner_service'), fn ($q) => $q->whereIn('id', DB::table('block_partner_service')->where('block_id', $b)->select('partner_service_id')));
            $i[] = $this->ind('referrals.services', 'Active partner services', (clone $services)->count(), note: $b ? 'covering this block' : 'Feature 8');
        }

        return ['title' => 'Referrals and partners', 'features' => 'Features 8 and 9', 'indicators' => $i];
    }

    private function fuelIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('fuel_enrolments')) {
            return null;
        }
        $e = $this->table('fuel_enrolments', 'block_id', $b);
        $i = [
            $this->ind('fuel.active', 'Households on LPG', (clone $e)->where('status', 'active')->count()),
            $this->ind('fuel.enrolled', 'Newly enrolled', $this->between(clone $e, 'enrolled_at', $from, $to)->count(), note: 'in the period'),
        ];
        if ($this->has('fuel_distributions')) {
            $d = DB::table('fuel_distributions')->join('fuel_enrolments', 'fuel_enrolments.id', '=', 'fuel_distributions.fuel_enrolment_id')->when($b, fn ($q) => $q->where('fuel_enrolments.block_id', $b));
            $refills = $this->between(clone $d, 'fuel_distributions.distributed_at', $from, $to)->whereIn('fuel_distributions.type', ['refill', 'starter_kit']);
            $i[] = $this->ind('fuel.cylinders', 'Cylinders handed over', (clone $refills)->count(), note: 'starter kits and refills in the period');
            $i[] = $this->ind('fuel.early', 'Early refills', (clone $refills)->where('fuel_distributions.early', true)->count());
        }
        if (class_exists(FuelService::class)) {
            $overdue = app(FuelService::class)->overdue();
            $i[] = $this->ind('fuel.overdue', 'Refills overdue now', $b ? $overdue->where('block_id', $b)->count() : $overdue->count());
        }

        return ['title' => 'Clean fuel', 'features' => 'Feature 17', 'indicators' => $i];
    }

    private function reforestationIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('reforestation_plots')) {
            return null;
        }
        $plots = $this->table('reforestation_plots', 'block_id', $b);
        $i = [
            $this->ind('reforestation.plots', 'Plots under restoration', (clone $plots)->where('status', '!=', 'closed')->count()),
            $this->ind('reforestation.area', 'Hectares', round((float) (clone $plots)->where('status', '!=', 'closed')->sum('area_ha'), 2), 'decimal', 'ha'),
        ];
        if ($this->has('planting_records')) {
            $p = $this->between($this->plantings($b), 'planting_records.planted_on', $from, $to);
            $i[] = $this->ind('reforestation.planted', 'Seedlings planted', (int) (clone $p)->sum('planting_records.seedlings'), note: 'in the period');
            $i[] = $this->ind('reforestation.participants', 'People who planted', (int) (clone $p)->sum('planting_records.participants'));
        }
        if (class_exists(ReforestationService::class)) {
            $service = app(ReforestationService::class);
            $figures = $b ? ($service->byBlock()->firstWhere('block.id', $b) ?? ['survival' => null, 'replant' => 0]) : $service->totals();
            $i[] = $this->ind('reforestation.survival', 'Seedling survival', $figures['survival'], 'pct', '%', 'latest survey per plot, weighted by seedlings');
            $i[] = $this->ind('reforestation.replant', 'Plots to replant', $figures['replant']);
        }

        return ['title' => 'Reforestation', 'features' => 'Feature 18', 'indicators' => $i];
    }

    private function privacyIndicators(Carbon $from, Carbon $to, ?int $b): ?array
    {
        if (! $this->has('data_access_flags') || $b) {
            return null;   // access review is programme-wide, not per block
        }
        $flags = DB::table('data_access_flags');

        return ['title' => 'Data protection', 'features' => 'Feature 19', 'indicators' => [
            $this->ind('privacy.flags', 'Access patterns flagged for review', $this->between(clone $flags, 'detected_at', $from, $to)->count(), note: 'in the period'),
            $this->ind('privacy.open', 'Flags awaiting review', (clone $flags)->where('status', 'open')->count()),
        ]];
    }

    // ------------------------------------------------------------------
    // Export
    // ------------------------------------------------------------------

    /** Rows for the CSV export: the indicators, then the block table. */
    public function csvRows(Carbon $from, Carbon $to, ?int $blockId = null, bool $forDonors = false): array
    {
        $rows = [['Section', 'Indicator', 'Value', 'Unit', 'Note']];
        $sections = $this->indicators($from, $to, $blockId);
        foreach ($forDonors ? $this->forDonors($sections) : $sections as $section) {
            foreach ($section['indicators'] as $ind) {
                $rows[] = [$section['title'], $ind['label'], $ind['value'] ?? '', $ind['unit'] ?? '', $ind['note'] ?? ''];
            }
        }
        if (! $blockId) {
            $columns = $this->blockColumns();
            $rows[] = [];
            $rows[] = array_merge(['Block', 'Name'], array_column($columns, 'label'));
            $byBlock = $this->byBlock($from, $to);
            foreach ($forDonors ? $this->byBlockForDonors($byBlock) : $byBlock as $row) {
                $rows[] = array_merge([$row['block']->code, $row['block']->name], array_values($row['values']));
            }
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // The public (donor) view
    // ------------------------------------------------------------------

    /**
     * Sections as an outsider may see them: internal sections are dropped and small counts in the
     * sensitive ones are replaced by "fewer than N" (config/reporting.php, key donor).
     *
     * @param  Collection<int, array<string,mixed>>  $sections
     */
    public function forDonors(Collection $sections): Collection
    {
        $hidden = (array) config('reporting.donor.hidden_sections', []);
        $sensitive = (array) config('reporting.donor.sensitive_sections', []);

        return $sections->reject(fn (array $s) => in_array($s['key'], $hidden, true))->map(function (array $s) use ($sensitive) {
            if (in_array($s['key'], $sensitive, true)) {
                $s['indicators'] = array_map(self::maskSmall(...), $s['indicators']);
            }

            return $s;
        })->values();
    }

    /** The headline figures for the public view. */
    public function headlineForDonors(Collection $headline): Collection
    {
        $protected = array_merge((array) config('reporting.donor.sensitive_sections', []), (array) config('reporting.donor.hidden_sections', []));

        return $headline->map(fn (array $i) => in_array(strtok($i['key'], '.'), $protected, true) ? self::maskSmall($i) : $i);
    }

    /** The block table for the public view. */
    public function byBlockForDonors(Collection $rows): Collection
    {
        $columns = (array) config('reporting.donor.sensitive_block_columns', []);

        return $rows->map(function (array $row) use ($columns) {
            foreach ($columns as $key) {
                if (array_key_exists($key, $row['values'])) {
                    $row['values'][$key] = self::maskSmall(['value' => $row['values'][$key], 'format' => 'int'])['value'];
                }
            }

            return $row;
        });
    }

    /** A whole-number count from 1 up to the minimum becomes "fewer than N"; so does such a count at the start of the note. */
    private static function maskSmall(array $indicator): array
    {
        $min = max(2, (int) config('reporting.donor.min_count', 5));
        $small = fn ($n) => is_numeric($n) && $n > 0 && $n < $min;
        if (isset($indicator['note']) && preg_match('/^(\d+)\b/', (string) $indicator['note'], $m) && $small($m[1])) {
            $indicator['note'] = "fewer than {$min}".substr((string) $indicator['note'], strlen($m[1]));
        }
        if (($indicator['format'] ?? 'int') === 'int' && $small($indicator['value'] ?? null)) {
            $indicator = ['value' => "fewer than {$min}", 'unit' => null] + $indicator;
        }

        return $indicator;
    }

    /** Human-readable value for an indicator. */
    public static function format(array $indicator): string
    {
        $v = $indicator['value'] ?? null;
        if ($v === null) {
            return '—';
        }
        if (is_string($v) && ! is_numeric($v)) {
            return $v;                      // text, including a masked count
        }

        return match ($indicator['format'] ?? 'int') {
            'money' => number_format((float) $v, 0),
            'decimal' => number_format((float) $v, is_float($v) && floor($v) != $v ? 1 : 0),
            'pct' => number_format((float) $v, 1),
            'text' => (string) $v,
            default => number_format((int) $v),
        };
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function ind(string $key, string $label, int|float|string|null $value, string $format = 'int', ?string $unit = null, ?string $note = null): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'format' => $format, 'unit' => $unit, 'note' => $note];
    }

    private function has(string $table): bool
    {
        $this->tables ??= array_fill_keys(array_column(Schema::getTables(), 'name'), true);   // one query for the whole report

        return isset($this->tables[$table]);
    }

    private function table(string $table, string $blockColumn, ?int $b): Builder
    {
        return DB::table($table)->when($b, fn ($q) => $q->where($table.'.'.$blockColumn, $b));
    }

    private function between(Builder $query, string $column, Carbon $from, Carbon $to): Builder
    {
        return $query->whereBetween($column, [$from, $to]);
    }

    private function households(?int $b): Builder
    {
        return $this->table('households', 'block_id', $b);
    }

    private function issuances(?int $b): Builder
    {
        return DB::table('distribution_issuances')->when($b, fn ($q) => $q->join('households', 'households.id', '=', 'distribution_issuances.household_id')->where('households.block_id', $b));
    }

    private function vouchers(?int $b): Builder
    {
        return DB::table('vouchers')->when($b, fn ($q) => $q->join('households', 'households.id', '=', 'vouchers.household_id')->where('households.block_id', $b));
    }

    private function redemptions(?int $b): Builder
    {
        return DB::table('voucher_redemptions')->when($b, fn ($q) => $q->join('vouchers', 'vouchers.id', '=', 'voucher_redemptions.voucher_id')->join('households', 'households.id', '=', 'vouchers.household_id')->where('households.block_id', $b));
    }

    private function plantings(?int $b): Builder
    {
        return DB::table('planting_records')->when($b, fn ($q) => $q->join('reforestation_plots', 'reforestation_plots.id', '=', 'planting_records.reforestation_plot_id')->where('reforestation_plots.block_id', $b));
    }
}
