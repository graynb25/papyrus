<?php

namespace Tests\Feature\Localization;

use App\Support\Localization\CatalogChecker;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * `l10n:check` against fixtures in a scratch directory.
 *
 * The command's checker is bound to the scratch root, so no test writes into
 * `lang/`. Each test states the exact line the command prints, because a
 * contributor acts on that line and a vague message is a failed guardrail.
 */
class CheckTranslationsCommandTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = $this->scratchPath('papyrus-l10n');
        mkdir($this->root.DIRECTORY_SEPARATOR.'lang', 0o777, true);
        $this->bindChecker();
    }

    /**
     * @param  list<string>  $catalogued
     */
    private function bindChecker(array $catalogued = ['en', 'es', 'fr', 'pt_BR']): void
    {
        $this->app->instance(CatalogChecker::class, new CatalogChecker($this->root, $catalogued));
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{int, string}
     */
    private function runCheck(array $options = []): array
    {
        $exit = Artisan::call('l10n:check', $options);

        /*
         * Symfony writes PHP_EOL, which is CRLF on Windows. The assertions state
         * the logical line, not the platform's separator.
         */
        return [$exit, str_replace("\r\n", "\n", Artisan::output())];
    }

    private function writeCatalog(string $locale, string $contents): void
    {
        $written = file_put_contents($this->root.DIRECTORY_SEPARATOR.'lang'.DIRECTORY_SEPARATOR.$locale.'.json', $contents);

        $this->assertNotFalse($written, "could not write the {$locale} fixture");
    }

    /**
     * @param  array<string, string>  $entries
     */
    private function catalog(array $entries): string
    {
        return json_encode(
            $entries,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        )."\n";
    }

    /**
     * A catalog whose values satisfy every value rule against their keys.
     *
     * @return array<string, string>
     */
    private function base(): array
    {
        return [
            'Hello' => 'Hola',
            'Hello :name' => 'Hola :name',
            '{1} :count item|[2,*] :count items' => '{1} :count elemento|[2,*] :count elementos',
            'Read <strong>now</strong>' => 'Lee <strong>ahora</strong>',
            ' Leading' => ' Con espacio',
            'Trailing ' => 'Con espacio ',
        ];
    }

    /**
     * @param  array<string, string>  $spanish
     * @param  array<string, string>|null  $french
     */
    private function writePair(array $spanish, ?array $french = null): void
    {
        $this->writeCatalog('es', $this->catalog($spanish));
        $this->writeCatalog('fr', $this->catalog($french ?? $spanish));
    }

    public function test_a_valid_pair_passes_with_an_exact_summary(): void
    {
        $this->writePair($this->base());

        [$exit, $output] = $this->runCheck(['--locale' => ['es', 'fr']]);

        $this->assertSame(0, $exit);
        $this->assertSame(
            "l10n:check coverage es: 6/6 (100%)\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check OK: 2 locale(s), coverage es 100%, fr 100%\n",
            $output,
        );
    }

    public function test_english_is_skipped_with_a_note(): void
    {
        [$exit, $output] = $this->runCheck(['--locale' => ['en']]);

        $this->assertSame(0, $exit);
        $this->assertSame(
            "l10n:check SKIP en: English is the source language and has no catalog file\n"
            ."l10n:check OK: 0 locale(s)\n",
            $output,
        );
    }

    public function test_a_missing_file_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [missing-file] -: the catalog file does not exist\n"
            ."l10n:check coverage fr: 0/6 (0%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_missing_key_is_reported(): void
    {
        $spanish = $this->base();
        $french = $this->base();
        unset($french['Hello :name']);
        $this->writePair($spanish, $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [missing-key] \"Hello :name\": the key is missing from the catalog\n"
            ."l10n:check coverage fr: 5/6 (83.3%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_an_extra_key_is_reported(): void
    {
        $french = $this->base();
        $french['Surprise'] = 'Sorpresa';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [extra-key] \"Surprise\": the key is not in the Spanish canonical catalog\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_reordered_key_is_reported(): void
    {
        $entries = $this->base();
        $order = array_keys($entries);
        [$order[0], $order[1]] = [$order[1], $order[0]];
        $french = [];

        foreach ($order as $key) {
            $french[$key] = $entries[$key];
        }

        $this->writePair($entries, $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [key-order] \"Hello :name\": expected after \"Hello\" (position 2), found position 1\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_key_order_detail_names_a_position_it_can_actually_compare(): void
    {
        $this->writeCatalog('es', $this->catalog(['A' => 'Alfa', 'B' => 'Beta', 'C' => 'Gama']));
        $this->writeCatalog('fr', $this->catalog(['C' => 'Gama', 'B' => 'Bêta', 'A' => 'Alfa']));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            "l10n:check FAIL lang/fr.json [key-order] \"B\": expected after \"A\" (position 3), found position 2\n",
            $output,
        );
        $this->assertStringNotContainsString('expected position 2, found position 2', $output);
    }

    public function test_a_placeholder_mismatch_is_reported(): void
    {
        $french = $this->base();
        $french['Hello :name'] = 'Bonjour';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [placeholder-mismatch] \"Hello :name\": expected [:name], found []\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_branch_mismatch_is_reported(): void
    {
        $french = $this->base();
        $french['Hello'] = 'Hola|Más';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [branch-mismatch] \"Hello\": expected 0 pipe(s), found 1\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_selector_mismatch_is_reported(): void
    {
        $key = '{1} :count item|[2,*] :count items';
        $french = $this->base();
        $french[$key] = '{1} :count elemento|:count elementos';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [selector-mismatch] \"{$key}\": expected [[2,*], {1}], found [{1}]\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_markup_mismatch_is_reported(): void
    {
        $french = $this->base();
        $french['Read <strong>now</strong>'] = 'Lee <em>ahora</em>';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [markup-mismatch] \"Read <strong>now</strong>\": expected [</strong>, <strong>], found [</em>, <em>]\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_an_edge_space_mismatch_is_reported(): void
    {
        $french = $this->base();
        $french[' Leading'] = 'Con espacio';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [edge-space-mismatch] \" Leading\": expected 1 leading and 0 trailing space(s), found 0 leading and 0 trailing\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_trailing_space_before_a_final_newline_is_counted(): void
    {
        $this->writePair(['Hello' => 'Hola'], ['Hello' => "Hola \n"]);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            "l10n:check FAIL lang/fr.json [edge-space-mismatch] \"Hello\": expected 0 leading and 0 trailing space(s), found 0 leading and 1 trailing\n",
            $output,
        );
    }

    public function test_an_empty_value_is_reported(): void
    {
        $french = $this->base();
        $french['Hello'] = '';
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [empty-value] \"Hello\": the value is empty\n"
            ."l10n:check coverage fr: 5/6 (83.3%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_duplicate_key_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog(['Hello' => 'Hola']));
        $this->writeCatalog('fr', "{\n    \"Hello\": \"Hola\",\n    \"Hello\": \"Otra\"\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [duplicate-key] \"Hello\": the key appears more than once in a JSON object\n"
            ."l10n:check coverage fr: 1/1 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_duplicate_key_inside_a_nested_object_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog(['Hello' => 'Hola', 'Nested' => 'Anidado']));
        $this->writeCatalog(
            'fr',
            "{\n    \"Hello\": \"Hola\",\n    \"Nested\": {\n        \"Inner\": \"Uno\",\n        \"Inner\": \"Dos\"\n    }\n}\n",
        );

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [duplicate-key] \"Inner\": the key appears more than once in a JSON object\n"
            ."l10n:check FAIL lang/fr.json [non-string-value] \"Nested\": the value must be a string, found array\n"
            ."l10n:check coverage fr: 1/2 (50%)\n"
            ."l10n:check FAILED: 2 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_duplicate_key_in_the_spanish_source_is_reported_for_a_single_locale_run(): void
    {
        $this->writeCatalog('es', "{\n    \"Hello\": \"Hola\",\n    \"Hello\": \"Otra\"\n}\n");
        $this->writeCatalog('fr', $this->catalog(['Hello' => 'Bonjour']));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/es.json [duplicate-key] \"Hello\": the key appears more than once in a JSON object\n"
            ."l10n:check coverage fr: 1/1 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_duplicate_key_in_the_spanish_source_is_reported_once_when_spanish_is_requested(): void
    {
        $this->writeCatalog('es', "{\n    \"Hello\": \"Hola\",\n    \"Hello\": \"Otra\"\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['es']]);

        $this->assertSame(1, $exit);
        $this->assertSame(1, substr_count($output, '[duplicate-key]'));
        $this->assertStringContainsString('l10n:check FAILED: 1 problem(s) in 1 locale(s)', $output);
    }

    public function test_a_bom_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));
        $this->writeCatalog('fr', "\xEF\xBB\xBF".$this->catalog($this->base()));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [bom] -: the file starts with a UTF-8 byte order mark\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_crlf_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));
        $this->writeCatalog('fr', str_replace("\n", "\r\n", $this->catalog($this->base())));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [crlf] -: the file must use LF line endings\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_invalid_utf8_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));
        $this->writeCatalog('fr', "{\n    \"Hello\": \"Hola\xC3\x28\"\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [invalid-utf8] -: the file is not valid UTF-8\n"
            ."l10n:check coverage fr: 0/6 (0%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_trailing_whitespace_is_reported(): void
    {
        $french = str_replace('    "Hello": "Hola",'."\n", '    "Hello": "Hola", '."\n", $this->catalog($this->base()));
        $this->writeCatalog('es', $this->catalog($this->base()));
        $this->writeCatalog('fr', $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [trailing-whitespace] -: line 2 ends with whitespace\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_missing_final_newline_is_reported_as_invalid_json(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));
        $this->writeCatalog('fr', rtrim($this->catalog($this->base()), "\n"));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [invalid-json] -: the file must end with a newline\n"
            ."l10n:check coverage fr: 6/6 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_two_space_indentation_is_reported_as_invalid_json(): void
    {
        $this->writeCatalog('es', $this->catalog(['Hello' => 'Hola']));
        $this->writeCatalog('fr', "{\n  \"Hello\": \"Hola\"\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [invalid-json] -: line 2 must use four-space indentation\n"
            ."l10n:check coverage fr: 1/1 (100%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_dash_in_a_key_and_a_value_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog(["Hello \u{2013} world" => "Hola \u{2014} mundo"]));

        [$exit, $output] = $this->runCheck(['--locale' => ['es']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/es.json [dash] \"Hello \u{2013} world\": the key contains an en dash (U+2013)\n"
            ."l10n:check FAIL lang/es.json [dash] \"Hello \u{2013} world\": the value contains an em dash (U+2014)\n"
            ."l10n:check coverage es: 1/1 (100%)\n"
            ."l10n:check FAILED: 2 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_malformed_json_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));
        $this->writeCatalog('fr', "{\n    \"Hello\": \"Hola\",\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);

        $lines = explode("\n", rtrim($output, "\n"));

        $this->assertCount(3, $lines);
        $this->assertStringStartsWith(
            'l10n:check FAIL lang/fr.json [invalid-json] -: the file is not valid JSON: ',
            $lines[0],
        );
        $this->assertSame('l10n:check coverage fr: 0/6 (0%)', $lines[1]);
        $this->assertSame('l10n:check FAILED: 1 problem(s) in 1 locale(s)', $lines[2]);
    }

    public function test_a_non_object_top_level_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog(['Hello' => 'Hola']));
        $this->writeCatalog('fr', "[\n    \"Hello\"\n]\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [not-object] -: the top level value must be a JSON object\n"
            ."l10n:check coverage fr: 0/1 (0%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_non_string_key_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog(['Hello' => 'Hola']));
        $this->writeCatalog('fr', "{\n    \"0\": \"zero\"\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            "l10n:check FAIL lang/fr.json [non-string-key] \"0\": object keys must be strings\n",
            $output,
        );
    }

    public function test_a_non_string_value_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog(['Hello' => 'Hola']));
        $this->writeCatalog('fr', "{\n    \"Hello\": 5\n}\n");

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [non-string-value] \"Hello\": the value must be a string, found int\n"
            ."l10n:check coverage fr: 0/1 (0%)\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_an_unknown_locale_is_reported(): void
    {
        $this->writeCatalog('es', $this->catalog($this->base()));

        [$exit, $output] = $this->runCheck(['--locale' => ['zz']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/zz.json [unknown-locale] -: zz is not listed in config/papyrus.php\n"
            ."l10n:check FAILED: 1 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_locale_filtering_checks_only_the_named_locale(): void
    {
        $french = $this->base();
        unset($french['Hello']);
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['es']]);

        $this->assertSame(0, $exit);
        $this->assertSame(
            "l10n:check coverage es: 6/6 (100%)\n"
            ."l10n:check OK: 1 locale(s), coverage es 100%\n",
            $output,
        );

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('[missing-key] "Hello"', $output);
        $this->assertStringNotContainsString('coverage es:', $output);
    }

    public function test_coverage_below_the_minimum_is_reported(): void
    {
        $french = $this->base();
        unset($french['Hello'], $french['Hello :name'], $french[' Leading']);
        $this->writePair($this->base(), $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr'], '--min-coverage' => '90']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            "l10n:check FAIL lang/fr.json [coverage] -: coverage 50% is below the required 90%\n",
            $output,
        );
        $this->assertStringContainsString('l10n:check FAILED: 4 problem(s) in 1 locale(s)', $output);
    }

    public function test_coverage_compares_the_raw_value_not_the_rounded_display(): void
    {
        $this->writeCatalog('es', $this->catalog(['One' => 'Uno', 'Two' => 'Dos', 'Three' => 'Tres']));
        $this->writeCatalog('fr', $this->catalog(['One' => 'Un', 'Two' => 'Deux']));

        [$exit, $output] = $this->runCheck(['--locale' => ['fr'], '--min-coverage' => '66.7']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            'l10n:check FAIL lang/fr.json [coverage] -: coverage 66.667% is below the required 66.7%',
            $output,
        );
    }

    public function test_coverage_at_1999_of_2000_against_100_is_reported(): void
    {
        $spanish = [];
        $french = [];

        for ($index = 1; $index <= 2000; $index++) {
            $spanish['Key '.$index] = 'Valor '.$index;

            if ($index <= 1999) {
                $french['Key '.$index] = 'Valeur '.$index;
            }
        }

        $this->writePair($spanish, $french);

        [$exit, $output] = $this->runCheck(['--locale' => ['fr'], '--min-coverage' => '100']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString(
            'l10n:check FAIL lang/fr.json [coverage] -: coverage 99.95% is below the required 100%',
            $output,
        );
    }

    public function test_problems_are_collected_in_a_stable_order(): void
    {
        $this->writeCatalog('es', $this->catalog(['Alpha' => 'Alfa', 'Beta :name' => 'Beta :name', 'Gamma' => 'Gama']));
        $this->writeCatalog(
            'fr',
            $this->catalog([
                'Alpha' => 'Alfa',
                'Beta :name' => 'Beta',
                'Gamma' => "Gama \u{2013} extra",
                'Delta' => 'Delta',
            ]),
        );

        [$exit, $output] = $this->runCheck(['--locale' => ['fr']]);

        $this->assertSame(1, $exit);
        $this->assertSame(
            "l10n:check FAIL lang/fr.json [extra-key] \"Delta\": the key is not in the Spanish canonical catalog\n"
            ."l10n:check FAIL lang/fr.json [placeholder-mismatch] \"Beta :name\": expected [:name], found []\n"
            ."l10n:check FAIL lang/fr.json [dash] \"Gamma\": the value contains an en dash (U+2013)\n"
            ."l10n:check coverage fr: 3/3 (100%)\n"
            ."l10n:check FAILED: 3 problem(s) in 1 locale(s)\n",
            $output,
        );
    }

    public function test_a_blank_locale_is_invalid_usage(): void
    {
        foreach (['', '   '] as $blank) {
            [$exit, $output] = $this->runCheck(['--locale' => [$blank]]);

            $this->assertSame(2, $exit, 'a blank --locale must be rejected');
            $this->assertStringContainsString('l10n:check: --locale must be a non-empty locale code.', $output);
        }
    }

    public function test_invalid_usage_exits_two(): void
    {
        [$exit, $output] = $this->runCheck(['--min-coverage' => 'abc']);

        $this->assertSame(2, $exit);
        $this->assertStringContainsString('--min-coverage must be a number between 0 and 100.', $output);

        [$exit, $output] = $this->runCheck(['--min-coverage' => '101']);

        $this->assertSame(2, $exit);
        $this->assertStringContainsString('--min-coverage must be a number between 0 and 100.', $output);

        [$exit, $output] = $this->runCheck(['--locale' => ['../escape']]);

        $this->assertSame(2, $exit);
        $this->assertStringContainsString('../escape is not a locale code.', $output);
    }

    public function test_the_real_catalogs_pass(): void
    {
        $this->app->forgetInstance(CatalogChecker::class);

        [$exit, $output] = $this->runCheck();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('l10n:check SKIP en:', $output);
        $this->assertStringContainsString('l10n:check OK: 3 locale(s), coverage es 100%, fr 100%, pt_BR 100%', $output);
        $this->assertStringNotContainsString('l10n:check FAIL', $output);
    }
}
