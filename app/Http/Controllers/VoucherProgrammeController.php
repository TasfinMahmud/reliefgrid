<?php

namespace App\Http\Controllers;

use App\Models\AssistanceCycle;
use App\Models\Block;
use App\Models\Voucher;
use App\Models\VoucherProgramme;
use App\Services\VoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Feature 16 – plan and issue value vouchers to entitled households.
 */
class VoucherProgrammeController extends Controller
{
    public function __construct(private readonly VoucherService $service) {}

    public function index(): View
    {
        $this->authorize('viewAny', VoucherProgramme::class);

        $programmes = VoucherProgramme::with('cycle')->withCount('vouchers')->orderByDesc('created_at')->get()
            ->map(function (VoucherProgramme $p) {
                $p->setAttribute('totals', $this->service->programmeTotals($p));

                return $p;
            });

        return view('vouchers.programmes.index', ['programmes' => $programmes]);
    }

    public function create(): View
    {
        $this->authorize('create', VoucherProgramme::class);

        return view('vouchers.programmes.create', ['cycles' => AssistanceCycle::active()->orderByDesc('starts_on')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', VoucherProgramme::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'assistance_cycle_id' => ['required', 'integer', 'exists:assistance_cycles,id'],
            'base_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'per_member_value' => ['required', 'numeric', 'min:0', 'max:100000'],
            'max_value' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:valid_from', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $programme = $this->service->createProgramme($data, $request->user());

        return redirect()->route('cash.programmes.show', $programme)->with('success', "Programme {$programme->code} created as a draft. Check the preview, then issue the vouchers.");
    }

    public function show(Request $request, VoucherProgramme $programme): View
    {
        $this->authorize('view', $programme);
        $programme->load(['cycle', 'createdBy', 'issuedBy']);

        $vouchers = $programme->isDraft() ? null : Voucher::with('household.block')->withSum('redemptions', 'amount')
            ->where('voucher_programme_id', $programme->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('household', fn ($h) => $h->search($request->string('q'))))
            ->orderBy('id')->paginate(25)->withQueryString();

        return view('vouchers.programmes.show', [
            'programme' => $programme,
            'preview' => $programme->isDraft() ? $this->service->preview($programme) : null,
            'totals' => $this->service->programmeTotals($programme),
            'vouchers' => $vouchers,
            'blocks' => Block::orderBy('code')->get(),
        ]);
    }

    public function issue(Request $request, VoucherProgramme $programme): RedirectResponse
    {
        $this->authorize('issue', $programme);
        $this->service->issue($programme, $request->user());

        return redirect()->route('cash.programmes.show', $programme)->with('success', $programme->vouchers()->count().' vouchers issued.');
    }

    public function close(Request $request, VoucherProgramme $programme): RedirectResponse
    {
        $this->authorize('close', $programme);
        $this->service->close($programme, $request->user());

        return redirect()->route('cash.programmes.show', $programme)->with('success', 'Programme closed. Remaining balances can no longer be spent.');
    }

    /** Printable sheet of voucher cards, optionally for one block. */
    public function print(Request $request, VoucherProgramme $programme): View
    {
        $this->authorize('view', $programme);
        abort_if($programme->isDraft(), 404);

        $vouchers = Voucher::with('household.block')->where('voucher_programme_id', $programme->id)
            ->where('status', 'active')
            ->when($request->filled('block_id'), fn ($q) => $q->whereHas('household', fn ($h) => $h->where('block_id', $request->integer('block_id'))))
            ->orderBy('id')->limit(200)->get();

        return view('vouchers.programmes.print', ['programme' => $programme, 'vouchers' => $vouchers]);
    }
}
