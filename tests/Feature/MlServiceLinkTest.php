<?php

namespace Tests\Feature;

use App\Services\ComplaintTriageService;
use App\Support\MlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The link to the optional ML service: off unless configured, never used by the test suite, and
 * left alone for a while after a connection that failed.
 */
class MlServiceLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_test_suite_runs_without_a_service_whatever_the_env_file_says(): void
    {
        // phpunit.xml clears ML_SERVICE_URL, so a developer's .env (START-ML-SERVICE.cmd writes it) cannot leak in
        $this->assertSame('', (string) config('ml.url'));
        $this->assertNull(MlService::url());

        Http::fake();
        $this->assertSame('keywords', app(ComplaintTriageService::class)->analyseMany(['No water for three days'])[0]['method']);
        Http::assertNothingSent();
    }

    public function test_the_configured_address_is_used_without_a_trailing_slash(): void
    {
        config(['ml.url' => ' http://ml.test/ ']);
        $this->assertSame('http://ml.test', MlService::url());
    }

    public function test_after_a_failed_connection_the_service_is_left_alone_for_a_minute(): void
    {
        config(['ml.url' => 'http://ml.test']);
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('Connection refused');
        });
        $triage = app(ComplaintTriageService::class);

        $this->assertSame('keywords', $triage->analyseMany(['No water for three days'])[0]['method']);
        $this->assertSame(1, $calls);
        $this->assertNull(MlService::url(), 'paused after the failed connection');

        $this->assertSame('keywords', $triage->analyseMany(['The roof is leaking'])[0]['method']);
        $this->assertSame(1, $calls, 'no second attempt while paused');

        $this->travel(61)->seconds();
        $this->assertSame('http://ml.test', MlService::url());
        $triage->analyseMany(['The roof is leaking']);
        $this->assertSame(2, $calls, 'tried again after a minute');

        MlService::retry();
        $this->assertSame('http://ml.test', MlService::url());
    }

    public function test_an_error_answer_does_not_pause_the_service(): void
    {
        config(['ml.url' => 'http://ml.test']);
        Http::fake(['ml.test/triage' => Http::sequence()
            ->push('down', 503)
            ->push(['results' => [['key' => 0, 'language' => 'en', 'category' => 'shelter', 'urgency' => 'normal', 'confidence' => 0.9]]])]);
        $triage = app(ComplaintTriageService::class);

        $this->assertSame('keywords', $triage->analyseMany(['The roof is leaking'])[0]['method']);
        $this->assertSame('http://ml.test', MlService::url());
        $this->assertSame('ml-service', $triage->analyseMany(['The roof is leaking'])[0]['method']);
    }
}
