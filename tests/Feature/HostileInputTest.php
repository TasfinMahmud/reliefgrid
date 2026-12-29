<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Whatever a browser, a script or a broken link sends, the application answers with a page, a redirect
 * or a validation message – never with a server error. Every route of every feature is called with
 * malformed values in every field the application knows (arrays where text is expected, text where
 * numbers and dates belong, numbers far out of range, control characters).
 */
class HostileInputTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_no_route_answers_malformed_input_with_a_server_error(): void
    {
        $admin = User::where('email', 'admin@reliefgrid.test')->firstOrFail();
        [$failures, $requests] = $this->bombard(fn (RoutingRoute $route) => ! in_array('guest', $route->gatherMiddleware(), true), $admin);

        $this->assertGreaterThan(800, $requests, 'the routes were found');
        $this->assertSame([], $failures, "Server errors on malformed input:\n".implode("\n", $failures));
    }

    public function test_the_sign_in_and_registration_pages_survive_malformed_input_too(): void
    {
        [$failures, $requests] = $this->bombard(fn (RoutingRoute $route) => in_array('guest', $route->gatherMiddleware(), true), null);

        $this->assertGreaterThan(20, $requests);
        $this->assertSame([], $failures, "Server errors on malformed input:\n".implode("\n", $failures));
    }

    /** @return array{0: string[], 1: int} */
    private function bombard(callable $wanted, ?User $user): array
    {
        $fields = $this->knownFields();
        $payloads = [
            'arrays' => array_fill_keys($fields, ['x' => ['y' => 'z']]),
            'text where numbers and dates belong' => array_fill_keys($fields, "'; DROP TABLE users; -- <script>alert(1)</script> ".str_repeat('A', 3000)),
            'numbers out of range' => array_fill_keys($fields, '-9'.str_repeat('9', 30)),
            'malformed dates and control characters' => array_fill_keys($fields, "0000-00-00 99:99 \u{202E}\0 ০১২৩"),
        ];
        $failures = [];
        $requests = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $this->fill($route);
            if ($uri === null || ! $wanted($route)) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            foreach ($payloads as $label => $payload) {
                $requests++;
                $client = $user ? $this->actingAs($user) : $this;
                $response = $method === 'GET' ? $client->get($uri.'?'.http_build_query($payload)) : $client->call($method, $uri, $payload);
                if ($response->getStatusCode() >= 500) {
                    $failures[] = sprintf('%s /%s [%s] %s: %s', $method, $route->uri(), $label, class_basename($response->exception ?? 'error'), mb_substr((string) $response->exception?->getMessage(), 0, 90));
                }
            }
        }

        return [$failures, $requests];
    }

    /** The route's address with its first model of each kind filled in, or null for a route this test leaves alone. */
    private function fill(RoutingRoute $route): ?string
    {
        $uri = $route->uri();
        $leaveAlone = str_starts_with($uri, '_') || str_starts_with($uri, 'storage/') || in_array($uri, ['up', 'logout'], true) || str_contains($uri, 'verify-email')
            || ($uri === 'profile' && in_array('DELETE', $route->methods(), true));      // closing the account would end the run
        if ($leaveAlone) {
            return null;
        }
        $types = [];
        $action = $route->getAction('uses');
        if (is_string($action) && str_contains($action, '@')) {
            [$class, $method] = explode('@', $action);
            foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType()?->getName();
                if ($type && is_subclass_of($type, Model::class)) {
                    $types[$parameter->getName()] = $type;
                }
            }
        }
        $bindings = $route->bindingFields();
        foreach ($route->parameterNames() as $name) {
            $model = isset($types[$name]) ? $types[$name]::query()->orderBy('id')->first() : null;
            if (! $model) {
                return $name === 'token' ? str_replace('{token}', 'not-a-real-token', '/'.$uri) : null;
            }
            $uri = preg_replace('/\{'.$name.'(:[^}]+)?\??\}/', (string) (isset($bindings[$name]) ? $model->{$bindings[$name]} : $model->getRouteKey()), $uri);
        }

        return '/'.$uri;
    }

    /** Every field name the controllers and form requests mention. */
    private function knownFields(): array
    {
        $fields = [];
        $files = array_merge(glob(app_path('Http/Controllers/*.php')), glob(app_path('Http/Controllers/*/*.php')), glob(app_path('Http/Requests/*.php')), glob(app_path('Http/Requests/*/*.php')));
        foreach ($files as $file) {
            $source = file_get_contents($file);
            preg_match_all("/'([a-z_]+)(?:\.\*)?(?:\.[a-z_]+)?' => \[/", $source, $rules);
            preg_match_all("/->(?:input|filled|string|integer|boolean|date|has|file|query|float)\('([a-z_]+)'/", $source, $reads);
            $fields = array_merge($fields, $rules[1], $reads[1]);
        }

        return array_values(array_unique($fields));
    }
}
