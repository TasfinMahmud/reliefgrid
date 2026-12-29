<?php

namespace Tests\Feature;

use App\Console\Commands\ExportMlRules;
use Tests\TestCase;

/**
 * The ML service reads the application's point tables and keyword lists from ml-service/rules.json.
 * These tests fail when somebody changes a config file and forgets to export it again.
 */
class MlRulesExportTest extends TestCase
{
    public function test_the_rule_file_of_the_ml_service_matches_the_configuration(): void
    {
        $path = base_path('ml-service/rules.json');
        if (! is_file($path)) {
            $this->markTestSkipped('The ml-service folder is not part of this checkout.');
        }
        $this->assertSame(
            ExportMlRules::rules(),
            json_decode((string) file_get_contents($path), true),
            'config/duplicates.php, forecast.php, triage.php or damage.php changed: run `php artisan ml:export-rules` and retrain the models.'
        );
        $this->artisan('ml:export-rules --check')->expectsOutputToContain('matches the configuration')->assertSuccessful();
    }

    public function test_the_check_fails_when_a_rule_changed_and_nothing_is_written(): void
    {
        $path = base_path('ml-service/rules.json');
        if (! is_file($path)) {
            $this->markTestSkipped('The ml-service folder is not part of this checkout.');
        }
        $before = file_get_contents($path);
        config(['duplicates.threshold' => config('duplicates.threshold') + 5]);

        $this->artisan('ml:export-rules --check')->expectsOutputToContain('out of date')->assertFailed();
        $this->assertSame($before, file_get_contents($path));
    }

    public function test_the_export_covers_every_table_the_service_scores_with(): void
    {
        $rules = ExportMlRules::rules();
        $this->assertSame(['duplicates', 'forecast', 'triage', 'damage'], array_keys($rules));
        $this->assertSame(config('duplicates.threshold'), $rules['duplicates']['threshold']);
        $this->assertSame(array_keys(config('triage.categories')), array_keys($rules['triage']['categories']));
        $this->assertContains('nai', $rules['triage']['language_words']['bn-latn']);
        $this->assertSame(config('damage.grades'), $rules['damage']['grades']);
        $this->assertStringEndsWith("}\n", ExportMlRules::json());
    }
}
