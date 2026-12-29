<?php

namespace App\Listeners;

use App\Services\AccessReviewService;
use Illuminate\Foundation\Http\Events\RequestHandled;

/**
 * Feature 19 – after every request, write an access-log row when the route shows personal data.
 * Discovered automatically by Laravel (app/Listeners). A logging failure never breaks the page the
 * person asked for, but it is reported (storage/logs): an audit log that fails silently is no audit log.
 */
class LogDataAccess
{
    public function __construct(private readonly AccessReviewService $access) {}

    public function handle(RequestHandled $event): void
    {
        rescue(fn () => $this->access->logRequest($event->request, $event->response), report: true);
    }
}
