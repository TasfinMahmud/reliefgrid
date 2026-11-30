<?php

namespace App\Http\Controllers;

use App\Enums\DistributionExceptionType;
use App\Models\DistributionSession;
use App\Services\DistributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

    public function verify(Request $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validate(['token_uid' => ['required', 'string', 'max:60']]);

        return response()->json($this->service->verify($session, $data['token_uid']));
    }

    public function issue(Request $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validate([
            'token_uid' => ['required', 'string', 'max:60'],
            'client_uuid' => ['nullable', 'uuid'],
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'proxy_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->service->issue($session, $data, $request->user());

        return response()->json($this->service->present($result), $result['status'] === 'rejected' ? 422 : 200);
    }

    public function sync(Request $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('sync', $session);
        $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:200'],
            'operations.*.kind' => ['required', Rule::in(['issue', 'exception'])],
            'operations.*.client_uuid' => ['required', 'uuid'],
            'operations.*.token_uid' => ['nullable', 'string', 'max:60'],
            'operations.*.issued_at' => ['nullable', 'date'],
            'operations.*.occurred_at' => ['nullable', 'date'],
            'operations.*.items' => ['nullable', 'array'],
            'operations.*.items.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'operations.*.proxy_name' => ['nullable', 'string', 'max:120'],
            'operations.*.type' => ['nullable', Rule::in(array_keys(DistributionExceptionType::manualOptions()))],
            'operations.*.details' => ['nullable', 'string', 'max:1000'],
        ]);

        $results = $this->service->sync($session, $request->input('operations'), $request->user());

        return response()->json(['results' => $results]);
    }

    public function exception(Request $request, DistributionSession $session): JsonResponse
    {
        $this->authorize('operate', $session);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(DistributionExceptionType::manualOptions()))],
            'token_uid' => ['nullable', 'string', 'max:60'],
            'details' => ['required', 'string', 'min:5', 'max:1000'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        $exception = $this->service->recordException($session, $data, $request->user());

        return response()->json(['status' => 'recorded', 'client_uuid' => $exception->client_uuid, 'message' => 'Exception recorded: '.$exception->type->label()]);
    }
}
