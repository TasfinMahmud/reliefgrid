<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportScopeRequest;
use App\Http\Requests\Reports\StoreShareReportRequest;
use App\Models\Block;
use App\Models\ReportShare;
use App\Services\ReportingService;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Feature 20 – coordination dashboard, exports and donor links.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportingService $reporting) {}

    public function index(ReportScopeRequest $request): View
    {
        $this->authorize('viewAny', ReportShare::class);
        [$period, $block] = $this->scope($request);

        return view('reports.index', $this->reportData($period, $block) + [
            'blocks' => Block::orderBy('code')->get(),
            'periods' => config('reporting.periods'),
            'shares' => ReportShare::with(['block', 'createdBy'])->orderByDesc('id')->get(),
            'query' => $request->only(['period', 'from', 'to', 'block']),
        ]);
    }

    public function print(ReportScopeRequest $request): View
    {
        $this->authorize('viewAny', ReportShare::class);
        [$period, $block] = $this->scope($request);

        return view('reports.print', $this->reportData($period, $block) + ['share' => null]);
    }

    public function export(ReportScopeRequest $request): StreamedResponse
    {
        $this->authorize('viewAny', ReportShare::class);
        [$period, $block] = $this->scope($request);

        return $this->csv($this->reporting->csvRows($period['from'], $period['to'], $block?->id), 'reliefgrid-report-'.$period['from']->format('Ymd').'-'.$period['to']->format('Ymd').($block ? '-'.$block->code : '').'.csv');
    }

    public function storeShare(StoreShareReportRequest $request): RedirectResponse
    {
        $this->authorize('create', ReportShare::class);
        $data = $request->validated();
        $period = $this->reporting->period($data['period'], $data['from'] ?? null, $data['to'] ?? null);
        $share = ReportShare::create([
            'token' => ReportShare::newToken(),
            'label' => trim($data['label']),
            'block_id' => $data['block_id'] ?? null,
            'period_from' => $period['from']->toDateString(),
            'period_to' => $period['to']->toDateString(),
            'created_by' => $request->user()->id,
            'expires_at' => now()->addDays((int) $data['expires_in_days']),
        ]);

        return redirect()->route('reports.index', array_filter(['period' => $data['period'], 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null, 'block' => $data['block_id'] ?? null]))
            ->with('success', 'Donor link created: '.$share->url().' (valid until '.$share->expires_at->format('d M Y').').');
    }

    public function revokeShare(ReportShare $share): RedirectResponse
    {
        $this->authorize('revoke', $share);
        $share->update(['revoked_at' => now()]);

        return redirect()->route('reports.index')->with('success', "Donor link “{$share->label}” revoked.");
    }

    /** Public, read-only, aggregated. No login: the token is the key, and it expires. */
    public function donor(ReportShare $share): View
    {
        abort_unless($share->isActive(), 404);
        $share->recordView();
        $period = $this->reporting->period('custom', $share->period_from->toDateString(), $share->period_to->toDateString());

        return view('reports.print', $this->reportData($period, $share->block, forDonors: true) + ['share' => $share]);
    }

    public function donorExport(ReportShare $share): StreamedResponse
    {
        abort_unless($share->isActive(), 404);
        $period = $this->reporting->period('custom', $share->period_from->toDateString(), $share->period_to->toDateString());

        return $this->csv($this->reporting->csvRows($period['from'], $period['to'], $share->block_id, forDonors: true), 'reliefgrid-donor-report-'.$period['from']->format('Ymd').'-'.$period['to']->format('Ymd').'.csv');
    }

    /** @return array{0: array, 1: ?Block} */
    private function scope(ReportScopeRequest $request): array
    {
        $period = $this->reporting->period($request->string('period')->toString() ?: null, $request->input('from'), $request->input('to'));
        $block = $request->filled('block') ? Block::find($request->integer('block')) : null;

        return [$period, $block];
    }

    /** @return array<string,mixed> */
    private function reportData(array $period, ?Block $block, bool $forDonors = false): array
    {
        $sections = $this->reporting->indicators($period['from'], $period['to'], $block?->id);
        $headline = $this->reporting->headline($period['from'], $period['to'], $block?->id, $sections);
        $byBlock = $block ? collect() : $this->reporting->byBlock($period['from'], $period['to']);

        return [
            'period' => $period,
            'block' => $block,
            'headline' => $forDonors ? $this->reporting->headlineForDonors($headline) : $headline,
            'sections' => $forDonors ? $this->reporting->forDonors($sections) : $sections,
            'columns' => $block ? [] : $this->reporting->blockColumns(),
            'byBlock' => $forDonors ? $this->reporting->byBlockForDonors($byBlock) : $byBlock,
            'generatedAt' => now(),
        ];
    }

    private function csv(array $rows, string $filename): StreamedResponse
    {
        return Csv::download($rows, $filename);
    }
}
