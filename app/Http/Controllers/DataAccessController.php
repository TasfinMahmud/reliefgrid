<?php

namespace App\Http\Controllers;

use App\Enums\AccessFlagStatus;
use App\Models\DataAccessFlag;
use App\Models\DataAccessLog;
use App\Models\User;
use App\Services\AccessReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Feature 19 – access review queue, the log, and each user's own trail.
 */
class DataAccessController extends Controller
{
    public function __construct(private readonly AccessReviewService $access) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DataAccessFlag::class);
        $status = $request->string('status')->toString() ?: 'open';
        $flags = DataAccessFlag::with(['user', 'reviewedBy'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('detected_at')->paginate(20)->withQueryString();

        return view('access.index', [
            'summary' => $this->access->summary(),
            'flags' => $flags,
            'status' => $status,
            'statuses' => AccessFlagStatus::cases(),
            'byUser' => $this->access->byUser(now()->subDays(6)->startOfDay(), now()->endOfDay()),
            'rules' => config('access.rules'),
        ]);
    }

    public function log(Request $request): View
    {
        $this->authorize('viewAny', DataAccessFlag::class);
        $logs = $this->filteredLog($request)->with('user')->orderByDesc('accessed_at')->paginate(50)->withQueryString();

        return view('access.log', [
            'logs' => $logs,
            'users' => User::orderBy('name')->get(['id', 'name']),
            'types' => DataAccessLog::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'filters' => $request->only(['user', 'type', 'from', 'to', 'sensitive', 'q']),
        ]);
    }

    /** CSV of the filtered log. This export is itself logged and flagged (route access.log.export). */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', DataAccessFlag::class);
        $logs = $this->filteredLog($request)->with('user')->orderBy('accessed_at')->limit(20000)->get();

        return response()->streamDownload(function () use ($logs) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Accessed at', 'User', 'Role', 'Action', 'Record', 'Sensitive', 'IP']);
            foreach ($logs as $log) {
                fputcsv($out, [$log->accessed_at->toDateTimeString(), $log->user->name, $log->user->roleLabel(), $log->action, $log->subject(), $log->sensitive ? 'yes' : 'no', $log->ip]);
            }
            fclose($out);
        }, 'reliefgrid-access-log-'.now()->format('Ymd-Hi').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function show(DataAccessFlag $flag): View
    {
        $this->authorize('view', $flag);
        $flag->load(['user', 'reviewedBy']);

        return view('access.show', [
            'flag' => $flag,
            'logs' => $flag->logs()->limit(200)->get(),
            'otherFlags' => DataAccessFlag::where('user_id', $flag->user_id)->where('id', '!=', $flag->id)->orderByDesc('detected_at')->limit(5)->get(),
        ]);
    }

    public function decide(Request $request, DataAccessFlag $flag): RedirectResponse
    {
        $this->authorize('review', $flag);
        $data = $request->validate([
            'status' => ['required', Rule::in(['justified', 'escalated', 'dismissed'])],
            'note' => ['nullable', 'string', 'max:500', 'required_if:status,justified,escalated'],
        ]);
        $this->access->decide($flag, AccessFlagStatus::from($data['status']), $data['note'] ?? null, $request->user());

        return redirect()->route('access.show', $flag)->with('success', "Flag {$flag->code} marked ".$data['status'].'.');
    }

    public function run(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', DataAccessFlag::class);
        $created = $this->access->review();

        return redirect()->route('access.index')->with('success', $created ? "Review run: {$created} new flag(s)." : 'Review run: nothing new to flag.');
    }

    /** Every user's own trail – what they opened in the last 30 days. */
    public function mine(Request $request): View
    {
        $logs = DataAccessLog::where('user_id', $request->user()->id)->between(now()->subDays(29)->startOfDay(), now()->endOfDay())->orderByDesc('accessed_at')->paginate(50);

        return view('access.mine', [
            'logs' => $logs,
            'flags' => DataAccessFlag::where('user_id', $request->user()->id)->orderByDesc('detected_at')->get(),
            'routes' => config('access.logged_routes'),
        ]);
    }

    private function filteredLog(Request $request)
    {
        return DataAccessLog::query()
            ->when($request->filled('user'), fn ($q) => $q->where('user_id', $request->integer('user')))
            ->when($request->filled('type'), fn ($q) => $q->where('subject_type', $request->string('type')))
            ->when($request->filled('q'), fn ($q) => $q->where('subject_label', 'like', '%'.strtoupper(trim($request->string('q'))).'%'))
            ->when($request->filled('sensitive'), fn ($q) => $q->where('sensitive', true))
            ->when($request->filled('from'), fn ($q) => $q->where('accessed_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('accessed_at', '<=', $request->date('to')->endOfDay()));
    }
}
