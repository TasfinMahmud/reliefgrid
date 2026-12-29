<?php

namespace App\Http\Controllers;

use App\Http\Requests\Distribution\ExceptionDistributionCounterRequest;
use App\Http\Requests\Distribution\IssueDistributionCounterRequest;
use App\Http\Requests\Distribution\SyncDistributionCounterRequest;
use App\Http\Requests\Distribution\VerifyDistributionCounterRequest;
use App\Models\DistributionSession;
use App\Services\DistributionService;
use Illuminate\Http\JsonResponse;

/**
 * Feature 3 – JSON endpoints used by the counter screen (public/js/distribution-counter.js).
 *
 * The screen calls verify/issue directly while online; while offline it keeps
 * writes in an IndexedDB queue and uploads them through sync() later.
 */
class DistributionCounterController extends Controller
{
    public function __construct(private readonly DistributionService $service) {}

    /** Data the device stores so it can keep verifying entitlements offline. */
    public function manifest(DistributionSession $session): JsonResponse
    {
        $this->authorize('view', $session);

        return response()->json($this->service->manifest($session->load('cycle')));
    }

    public function verify(VerifyDistributionCounterRequest $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validated();

        return response()->json($this->service->verify($session, $data['token_uid']));
    }

    public function issue(IssueDistributionCounterRequest $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validated();

        $result = $this->service->issue($session, $data, $request->user());

        return response()->json($this->service->present($result), $result['status'] === 'rejected' ? 422 : 200);
    }

    public function sync(SyncDistributionCounterRequest $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('sync', $session);
        $request->validated();

        $results = $this->service->sync($session, $request->input('operations'), $request->user());

        return response()->json(['results' => $results]);
    }

    public function exception(ExceptionDistributionCounterRequest $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validated();
        $exception = $this->service->recordException($session, $data, $request->user());

        return response()->json(['status' => 'recorded', 'client_uuid' => $exception->client_uuid, 'message' => 'Exception recorded: '.$exception->type->label()]);
    }
}
