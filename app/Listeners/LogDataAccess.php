<?php

namespace App\Listeners;

use App\Services\AccessReviewService;
use Illuminate\Foundation\Http\Events\RequestHandled;

/**
 * Feature 19 – after every request, write an access-log row when the route shows personal data.
 * Discovered automatically by Laravel (app/Listeners); never breaks a page: a logging failure
 * (for example before the migration has run) is swallowed.
 */
class LogDataAccess
{
    public function __construct(private readonly AccessReviewService $access) {}

    public function handle(RequestHandled $event): void
    {
        rescue(fn () => $this->access->logRequest($event->request, $event->response), report: false);
    }
}
