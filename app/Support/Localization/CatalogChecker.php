<?php

namespace App\Support\Localization;

use JsonException;

/**
 * The rules behind `l10n:check`, kept out of the command so tests can point
 * them at a scratch directory instead of the repository's own catalogs.
 *
 * ## Why the formatting rules use `invalid-json`
 *
 * The agreed rule set has one encoding rule per measured defect (`bom`, `crlf`,
 * `invalid-utf8`, `trailing-whitespace`) but no separate rule for a missing final
 * newline or for indentation. Both are reported as `invalid-json` with a detail
 * that names the real problem, rather than inventing a rule name the rest of the
 * process does not know.
 *
 * ## Why a problem carries a locale
 *
 * The printed line is file based, because that is what a contributor needs to
 * open. The command still has to count how many locales failed, and a problem in
 * the canonical Spanish catalog can be found while checking French, so the
 * locale is carried alongside the line instead of being guessed from the path.
 */
final class CatalogChecker
{
    public const SOURCE_LOCALE = 'es';

    /**
     * @param  string  $root  The directory that holds `lang/`.
     * @param  list<string>  $catalogued  The locales allowed by `config/papyrus.php`.
     */
    public function __construct(
        private readonly string $root,
        private readonly array $catalogued,
    ) {}

    /**
     * Check the requested locales and report every problem found.
     *
     * @param  list<string>  $locales
     * @return array{
     *     problems: list<array{locale: string, file: string, rule: string, key: string, detail: string}>,
     *     summaries: list<array{locale: string, present: int, total: int, coverage: float|null}>,
     *     skipped: list<string>
     * }
     */
    public function check(array $locales, ?float $minCoverage = null): array
    {
        $problems = [];
        $summaries = [];
        $skipped = [];
        $requested = [];

        foreach ($locales as $locale) {
            if ($locale === '' || in_array($locale, $requested, true)) {
                continue;
            }

            $requested[] = $locale;
        }

        $source = $this->needsSource($requested)
            ? $this->sourceCatalog($requested, $problems)
            : [];

        foreach ($requested as $locale) {
            if ($locale === 'en') {
                $skipped[] = $locale;

                continue;
            }

            $file = 'lang/'.$locale.'.json';

            if (! in_array($locale, $this->catalogued, true)) {
                $this->fail($problems, $locale, $file, 'unknown-locale', null, "{$locale} is not listed in config/papyrus.php");

                continue;
            }

            $path = $this->root.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.$locale.'.json';

            if (! is_file($path)) {
                $this->fail($problems, $locale, $file, 'missing-file', null, 'the catalog file does not exist');
                $summaries[] = $this->summary($locale, 0, count($source));

                continue;
            }

            $bytes = file_get_contents($path);

            if ($bytes === false) {
                $this->fail($problems, $locale, $file, 'missing-file', null, 'the catalog file could not be read');
                $summaries[] = $this->summary($locale, 0, count($source));

                continue;
            }

            $catalog = $this->inspect($locale, $file, $bytes, $problems);

            if ($catalog !== null) {
                $this->types($locale, $file, $catalog, $problems);
                $this->parity($locale, $file, $catalog, $source, $problems);
                $this->values($locale, $file, $catalog, $problems);
            }

            $summary = $this->summary($locale, $this->present($catalog ?? [], $source), count($source));

            if ($minCoverage !== null && $summary['coverage'] !== null
                && $summary['coverage'] < $minCoverage) {
                $this->fail(
                    $problems,
                    $locale,
                    $file,
                    'coverage',
                    null,
                    'coverage '.$this->percent($summary['coverage'], 3).' is below the required '.$this->percent($minCoverage, 3),
                );
            }

            $summaries[] = $summary;
        }

        return ['problems' => $problems, 'summaries' => $summaries, 'skipped' => $skipped];
    }

    /**
     * Whether any requested locale needs the canonical catalog.
     *
     * English is skipped, and an unknown locale is rejected before its file is
     * read, so neither should make a missing Spanish catalog a second failure.
     *
     * @param  list<string>  $requested
     */
    private function needsSource(array $requested): bool
    {
        foreach ($requested as $locale) {
            if ($locale !== 'en' && in_array($locale, $this->catalogued, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The canonical Spanish catalog, used for parity and the coverage divisor.
     *
     * When Spanish is not among the requested locales its own defects would
     * otherwise be silent, so a source that cannot be read is reported here.
     *
     * @param  list<string>  $requested
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     * @return array<string, string>
     */
    private function sourceCatalog(array $requested, array &$problems): array
    {
        $path = $this->root.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.self::SOURCE_LOCALE.'.json';
        $reported = in_array(self::SOURCE_LOCALE, $requested, true);

        if (! is_file($path)) {
            if (! $reported) {
                $this->fail($problems, self::SOURCE_LOCALE, 'lang/es.json', 'missing-file', null, 'the canonical catalog does not exist');
            }

            return [];
        }

        $bytes = file_get_contents($path);

        if ($bytes === false) {
            if (! $reported) {
                $this->fail($problems, self::SOURCE_LOCALE, 'lang/es.json', 'missing-file', null, 'the canonical catalog could not be read');
            }

            return [];
        }

        /*
         * A BOM is reported by the Spanish pass itself. Stripping it here keeps
         * one defect from also making every other locale look unparityable.
         */
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        try {
            $decoded = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            if (! $reported) {
                $this->fail($problems, self::SOURCE_LOCALE, 'lang/es.json', 'invalid-json', null, 'the canonical catalog is not valid JSON');
            }

            return [];
        }

        if (! is_array($decoded)) {
            if (! $reported) {
                $this->fail($problems, self::SOURCE_LOCALE, 'lang/es.json', 'not-object', null, 'the canonical catalog must be a JSON object');
            }

            return [];
        }

        /*
         * A requested Spanish catalog is inspected by its own pass, which
         * reports duplicates. When it is only loaded for parity, an
         * unreported duplicate here would be invisible to a single locale
         * run such as `--locale=fr`.
         */
        if (! $reported) {
            foreach ($this->duplicateKeys($bytes) as $duplicate) {
                $this->fail($problems, self::SOURCE_LOCALE, 'lang/es.json', 'duplicate-key', $duplicate, 'the key appears more than once in a JSON object');
            }
        }

        $source = [];

        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $source[$key] = is_string($value) ? $value : '';
            }
        }

        return $source;
    }

    /**
     * File level checks, returning the decoded catalog or null when it cannot be used.
     *
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     * @return array<int|string, mixed>|null
     */
    private function inspect(string $locale, string $file, string $bytes, array &$problems): ?array
    {
        $body = $bytes;

        if (str_starts_with($body, "\xEF\xBB\xBF")) {
            $this->fail($problems, $locale, $file, 'bom', null, 'the file starts with a UTF-8 byte order mark');
            $body = substr($body, 3);
        }

        if (! mb_check_encoding($body, 'UTF-8')) {
            $this->fail($problems, $locale, $file, 'invalid-utf8', null, 'the file is not valid UTF-8');

            return null;
        }

        if (str_contains($body, "\r")) {
            $this->fail($problems, $locale, $file, 'crlf', null, 'the file must use LF line endings');
        }

        if ($body !== '' && ! str_ends_with($body, "\n")) {
            $this->fail($problems, $locale, $file, 'invalid-json', null, 'the file must end with a newline');
        }

        $lines = explode("\n", $body);

        foreach ($lines as $index => $line) {
            if (preg_match('/[ \t]+$/', rtrim($line, "\r")) === 1) {
                $this->fail($problems, $locale, $file, 'trailing-whitespace', null, 'line '.($index + 1).' ends with whitespace');
            }
        }

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            $length = strspn($line, " \t");
            $indent = substr($line, 0, $length);

            if (str_contains($indent, "\t") || $length % 4 !== 0) {
                $this->fail($problems, $locale, $file, 'invalid-json', null, 'line '.($index + 1).' must use four-space indentation');
            }
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->fail($problems, $locale, $file, 'invalid-json', null, 'the file is not valid JSON: '.$exception->getMessage());

            return null;
        }

        if (! is_array($decoded) || ! str_starts_with(ltrim($body), '{')) {
            $this->fail($problems, $locale, $file, 'not-object', null, 'the top level value must be a JSON object');

            return null;
        }

        foreach ($this->duplicateKeys($body) as $duplicate) {
            $this->fail($problems, $locale, $file, 'duplicate-key', $duplicate, 'the key appears more than once in a JSON object');
        }

        return $decoded;
    }

    /**
     * Report keys and values whose JSON types are not the string pair the catalog requires.
     *
     * @param  array<int|string, mixed>  $catalog
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     */
    private function types(string $locale, string $file, array $catalog, array &$problems): void
    {
        foreach ($catalog as $key => $value) {
            if (! is_string($key)) {
                $this->fail($problems, $locale, $file, 'non-string-key', (string) $key, 'object keys must be strings');
            }

            if (! is_string($value)) {
                $this->fail($problems, $locale, $file, 'non-string-value', (string) $key, 'the value must be a string, found '.get_debug_type($value));
            }
        }
    }

    /**
     * The key set and key order against `lang/es.json`.
     *
     * Spanish skips parity because it is the catalog every other locale is
     * compared with.
     *
     * @param  array<int|string, mixed>  $catalog
     * @param  array<string, string>  $source
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     */
    private function parity(string $locale, string $file, array $catalog, array $source, array &$problems): void
    {
        if ($locale === self::SOURCE_LOCALE) {
            return;
        }

        foreach (array_keys($source) as $key) {
            if (! array_key_exists($key, $catalog)) {
                $this->fail($problems, $locale, $file, 'missing-key', $key, 'the key is missing from the catalog');
            }
        }

        foreach (array_keys($catalog) as $key) {
            if (! array_key_exists($key, $source)) {
                $this->fail($problems, $locale, $file, 'extra-key', (string) $key, 'the key is not in the Spanish canonical catalog');
            }
        }

        /** @var array<int|string, int> $positions */
        $positions = array_flip(array_keys($catalog));
        $last = -1;
        $lastKey = null;

        foreach (array_keys($source) as $key) {
            if (! array_key_exists($key, $positions)) {
                continue;
            }

            $actual = $positions[$key];

            if ($lastKey !== null && $actual < $last) {
                $this->fail($problems, $locale, $file, 'key-order', $key, 'expected after '.$this->encodeKey($lastKey).' (position '.($last + 1).'), found position '.($actual + 1));
            }

            if ($actual > $last) {
                $last = $actual;
                $lastKey = $key;
            }
        }
    }

    /**
     * The value contract every key carries: placeholders, branches, selectors,
     * markup, edge spaces, non-empty text and the project dash rule.
     *
     * @param  array<int|string, mixed>  $catalog
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     */
    private function values(string $locale, string $file, array $catalog, array &$problems): void
    {
        foreach ($catalog as $key => $value) {
            $source = (string) $key;

            $this->dashes($problems, $locale, $file, $source, 'the key', $source);

            if (! is_string($value)) {
                continue;
            }

            $this->dashes($problems, $locale, $file, $source, 'the value', $value);

            if (trim($value) === '') {
                $this->fail($problems, $locale, $file, 'empty-value', $source, 'the value is empty');

                continue;
            }

            $expected = $this->placeholders($source);
            $actual = $this->placeholders($value);

            if ($expected !== $actual) {
                $this->fail($problems, $locale, $file, 'placeholder-mismatch', $source, $this->listDetail('expected', $expected, $actual));
            }

            $expected = substr_count($source, '|');
            $actual = substr_count($value, '|');

            if ($expected !== $actual) {
                $this->fail($problems, $locale, $file, 'branch-mismatch', $source, "expected {$expected} pipe(s), found {$actual}");
            }

            $expected = $this->selectors($source);
            $actual = $this->selectors($value);

            if ($expected !== $actual) {
                $this->fail($problems, $locale, $file, 'selector-mismatch', $source, $this->listDetail('expected', $expected, $actual));
            }

            $expected = $this->markup($source);
            $actual = $this->markup($value);

            if ($expected !== $actual) {
                $this->fail($problems, $locale, $file, 'markup-mismatch', $source, $this->listDetail('expected', $expected, $actual));
            }

            $expected = $this->edgeSpaces($source);
            $actual = $this->edgeSpaces($value);

            if ($expected !== $actual) {
                $this->fail(
                    $problems,
                    $locale,
                    $file,
                    'edge-space-mismatch',
                    $source,
                    "expected {$expected[0]} leading and {$expected[1]} trailing space(s), found {$actual[0]} leading and {$actual[1]} trailing",
                );
            }
        }
    }

    /**
     * Report a dash in a key or value. The project allows neither U+2013 nor U+2014.
     *
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     */
    private function dashes(array &$problems, string $locale, string $file, string $key, string $where, string $text): void
    {
        $dashes = ["\u{2013}" => 'en dash (U+2013)', "\u{2014}" => 'em dash (U+2014)'];

        foreach ($dashes as $dash => $name) {
            if (str_contains($text, $dash)) {
                $this->fail($problems, $locale, $file, 'dash', $key, $where.' contains an '.$name);
            }
        }
    }

    /**
     * Keys repeated inside any JSON object, found from the raw text.
     *
     * `json_decode` keeps only the last value, so a repeated key is invisible in
     * the decoded array. The walk keeps a stack of object contexts and asks, for
     * every string token, whether the next non-space character is a colon: that
     * is what makes it a key rather than a value.
     *
     * @return list<string>
     */
    private function duplicateKeys(string $json): array
    {
        /** @var list<array{type: string, keys: array<string, true>}> $stack */
        $stack = [];
        /** @var list<string> $duplicates */
        $duplicates = [];
        $length = strlen($json);
        $index = 0;

        while ($index < $length) {
            $character = $json[$index];

            if ($character === '"') {
                [$token, $next] = $this->stringToken($json, $index);
                $lookahead = $next;

                while ($lookahead < $length && ctype_space($json[$lookahead])) {
                    $lookahead++;
                }

                $top = count($stack) - 1;

                if ($lookahead < $length && $json[$lookahead] === ':' && $top >= 0 && $stack[$top]['type'] === 'object') {
                    $decoded = json_decode($token, true);

                    if (is_string($decoded)) {
                        if (isset($stack[$top]['keys'][$decoded])) {
                            $duplicates[] = $decoded;
                        } else {
                            $stack[$top]['keys'][$decoded] = true;
                        }
                    }
                }

                $index = $next;

                continue;
            }

            if ($character === '{') {
                $stack[] = ['type' => 'object', 'keys' => []];
            } elseif ($character === '[') {
                $stack[] = ['type' => 'array', 'keys' => []];
            } elseif ($character === '}' || $character === ']') {
                array_pop($stack);
            }

            $index++;
        }

        return $duplicates;
    }

    /**
     * One JSON string token, including its quotes, and the offset after it.
     *
     * @return array{string, int}
     */
    private function stringToken(string $json, int $start): array
    {
        $length = strlen($json);
        $index = $start + 1;

        while ($index < $length) {
            if ($json[$index] === '\\') {
                $index += 2;

                continue;
            }

            if ($json[$index] === '"') {
                return [substr($json, $start, $index - $start + 1), $index + 1];
            }

            $index++;
        }

        return [substr($json, $start), $length];
    }

    /**
     * How many source keys are present with a non-empty value.
     *
     * Extra keys do not count: coverage measures the English surface a locale
     * can actually show, not how much text the file contains.
     *
     * @param  array<int|string, mixed>  $catalog
     * @param  array<string, string>  $source
     */
    private function present(array $catalog, array $source): int
    {
        $count = 0;

        foreach (array_keys($source) as $key) {
            if (! array_key_exists($key, $catalog)) {
                continue;
            }

            $value = $catalog[$key];

            if (is_string($value) && trim($value) !== '') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array{locale: string, present: int, total: int, coverage: float|null}
     */
    private function summary(string $locale, int $present, int $total): array
    {
        return [
            'locale' => $locale,
            'present' => $present,
            'total' => $total,
            'coverage' => $total === 0 ? null : $present * 100 / $total,
        ];
    }

    /**
     * @param  list<array{locale: string, file: string, rule: string, key: string, detail: string}>  $problems
     */
    private function fail(array &$problems, string $locale, string $file, string $rule, ?string $key, string $detail): void
    {
        $problems[] = [
            'locale' => $locale,
            'file' => $file,
            'rule' => $rule,
            'key' => $key === null ? '-' : $this->encodeKey($key),
            'detail' => $detail,
        ];
    }

    private function encodeKey(string $key): string
    {
        return json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $actual
     */
    private function listDetail(string $label, array $expected, array $actual): string
    {
        return $label.' ['.implode(', ', $expected).'], found ['.implode(', ', $actual).']';
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $line): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $line, $matches);

        $placeholders = $matches[0];
        sort($placeholders);

        return $placeholders;
    }

    /**
     * @return list<string>
     */
    private function selectors(string $line): array
    {
        preg_match_all('/\{\d+(?:,\d*)?\}|\[\d+,\*\]/', $line, $matches);

        $selectors = $matches[0];
        sort($selectors);

        return $selectors;
    }

    /**
     * @return list<string>
     */
    private function markup(string $line): array
    {
        preg_match_all('/<[^>]+>|&[A-Za-z][A-Za-z0-9]*;|&#\d+;/', $line, $matches);

        $markup = $matches[0];
        sort($markup);

        return $markup;
    }

    /**
     * @return array{int, int}
     */
    private function edgeSpaces(string $line): array
    {
        /*
         * The parity test measures these with `^ *` and ` *$`. PCRE's `$`
         * also matches before a final newline, so a value ending in a space
         * and then a newline has one trailing space; rtrim() alone counted
         * zero. The same expressions keep both signals equal.
         */
        preg_match('/^ */', $line, $leading);
        preg_match('/ *$/', $line, $trailing);

        return [strlen($leading[0] ?? ''), strlen($trailing[0] ?? '')];
    }

    private function percent(float $value, int $precision = 1): string
    {
        $formatted = number_format($value, $precision, '.', '');

        return rtrim(rtrim($formatted, '0'), '.').'%';
    }
}
