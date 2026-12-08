<?php

namespace App\Console\Commands;

use App\Support\Locale;
use App\Support\Localization\CatalogChecker;
use Illuminate\Console\Command;

/**
 * The fast translation signal, run by the `l10n:check` Composer script.
 *
 * The rules live in {@see CatalogChecker}. This command owns the options, the
 * printed line format and the exit codes, because a contributor and CI both act
 * on those and they must not drift between the checker and its tests.
 */
class CheckTranslations extends Command
{
    protected $signature = 'l10n:check {--locale=*} {--min-coverage=}';

    protected $description = 'Check translation catalogs for structure, parity, encoding and coverage';

    public function handle(): int
    {
        /*
         * The checker takes the catalog root and the catalogued locale list, so
         * the container cannot build it on its own. Tests bind a scratch
         * instance; a normal run gets the repository's own paths.
         */
        $checker = $this->laravel->bound(CatalogChecker::class)
            ? $this->laravel->make(CatalogChecker::class)
            : new CatalogChecker(base_path(), Locale::catalogued());

        $minimum = null;
        $raw = $this->option('min-coverage');

        if (is_string($raw) && $raw !== '') {
            if (! is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                $this->error('l10n:check: --min-coverage must be a number between 0 and 100.');

                return self::INVALID;
            }

            $minimum = (float) $raw;
        }

        $locales = $this->locales();

        if ($locales === null) {
            return self::INVALID;
        }

        $result = $checker->check($locales, $minimum);

        foreach ($result['skipped'] as $locale) {
            $this->line("l10n:check SKIP {$locale}: English is the source language and has no catalog file");
        }

        foreach ($result['problems'] as $problem) {
            $this->line("l10n:check FAIL {$problem['file']} [{$problem['rule']}] {$problem['key']}: {$problem['detail']}");
        }

        foreach ($result['summaries'] as $summary) {
            $coverage = $summary['coverage'] === null ? 'n/a' : $this->percent($summary['coverage']);
            $this->line("l10n:check coverage {$summary['locale']}: {$summary['present']}/{$summary['total']} ({$coverage})");
        }

        if ($result['problems'] !== []) {
            $failed = [];

            foreach ($result['problems'] as $problem) {
                $failed[$problem['locale']] = true;
            }

            $this->line('l10n:check FAILED: '.count($result['problems']).' problem(s) in '.count($failed).' locale(s)');

            return self::FAILURE;
        }

        $coverage = [];

        foreach ($result['summaries'] as $summary) {
            $coverage[] = $summary['locale'].' '.($summary['coverage'] === null ? 'n/a' : $this->percent($summary['coverage']));
        }

        $line = 'l10n:check OK: '.count($result['summaries']).' locale(s)';

        if ($coverage !== []) {
            $line .= ', coverage '.implode(', ', $coverage);
        }

        $this->line($line);

        return self::SUCCESS;
    }

    /**
     * The locales to check, or null when an option value is not a locale code.
     *
     * Passing no `--locale` checks every catalogued locale. English is included
     * there so the checker skips it with a note rather than a reader wondering
     * why the source language is absent from the list.
     *
     * @return list<string>|null
     */
    private function locales(): ?array
    {
        $given = $this->option('locale');

        if ($given === []) {
            return Locale::catalogued();
        }

        $locales = [];

        foreach ($given as $locale) {
            if (! is_string($locale) || trim($locale) === '') {
                $this->error('l10n:check: --locale must be a non-empty locale code.');

                return null;
            }

            $normalized = Locale::normalize($locale) ?? trim($locale);

            if (preg_match('/^[A-Za-z0-9_-]+$/', $normalized) !== 1) {
                $this->error("l10n:check: {$locale} is not a locale code.");

                return null;
            }

            if (! in_array($normalized, $locales, true)) {
                $locales[] = $normalized;
            }
        }

        return $locales;
    }

    private function percent(float $value): string
    {
        $formatted = number_format($value, 1, '.', '');

        return rtrim(rtrim($formatted, '0'), '.').'%';
    }
}
