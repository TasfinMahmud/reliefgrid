<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * The ML service scores with the same point tables and keyword lists as the PHP rules. They live
 * in config/*.php; this command writes them to ml-service/rules.json so that the two never drift.
 * Run it after changing config/duplicates.php, forecast.php, triage.php or damage.php, then retrain.
 */
class ExportMlRules extends Command
{
    protected $signature = 'ml:export-rules {--check : Only report whether ml-service/rules.json is up to date}';

    protected $description = 'Write the rule tables the ML service shares with the application to ml-service/rules.json';

    public function handle(): int
    {
        $path = base_path('ml-service/rules.json');
        $json = self::json();
        $current = is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : null;

        if ($this->option('check')) {
            if ($current === $json) {
                $this->info('ml-service/rules.json matches the configuration.');

                return self::SUCCESS;
            }
            $this->error('ml-service/rules.json is out of date – run `php artisan ml:export-rules` and retrain the models.');

            return self::FAILURE;
        }
        if (! is_dir(dirname($path))) {
            $this->error('The ml-service folder is missing.');

            return self::FAILURE;
        }
        file_put_contents($path, $json);
        $this->info($current === $json ? 'ml-service/rules.json was already up to date.' : 'ml-service/rules.json written – retrain with `python train.py`.');

        return self::SUCCESS;
    }

    /** @return array<string,mixed> */
    public static function rules(): array
    {
        $unique = fn (array $words) => array_values(array_unique($words));

        return [
            'duplicates' => [
                'points' => config('duplicates.points'),
                'name_floor' => config('duplicates.name_floor'),
                'age_tolerance' => config('duplicates.age_tolerance'),
                'threshold' => config('duplicates.threshold'),
                'name_aliases' => config('duplicates.name_aliases'),
            ],
            'forecast' => ['alpha' => config('forecast.alpha'), 'beta' => config('forecast.beta')],
            'triage' => [
                'categories' => collect(config('triage.categories'))
                    ->map(fn (array $c) => ['default_urgency' => $c['default_urgency'], 'keywords' => $unique($c['keywords'])])->all(),
                'urgency_keywords' => collect(config('triage.urgency_keywords'))->map($unique)->all(),
                'sensitive' => config('triage.sensitive'),
                'language_words' => collect(config('triage.language_words'))->map($unique)->all(),
                'language_suffixes' => config('triage.language_suffixes'),
            ],
            'damage' => ['points' => config('damage.points'), 'exposure' => config('damage.exposure'), 'grades' => config('damage.grades')],
        ];
    }

    public static function json(): string
    {
        return json_encode(self::rules(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }
}
