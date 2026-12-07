# Community translations

> **Status: proposed.** Phase 1 is not implemented yet. Do not open community
> contributions until `l10n:check`, the glossary, and the native-review rule exist.
> Until then, treat the current catalogs as AI drafts.

This document explains how Papyrus translations are structured, how a community
translation is proposed, reviewed, validated and released, and what must be built
before the first external contribution is accepted.

## Why this exists

Papyrus is a reader application used in several languages. The current Spanish,
French, and Brazilian Portuguese catalogs are AI drafts with an independent AI
review. No native speaker has reviewed them.

Community translations are valuable, but they are also a maintenance and security
surface. A translation can break layout, expose a raw key, change the meaning of a
security warning, or execute code if a community member edits a PHP catalog. The
process below keeps the contribution path small enough for a one-person project
while still allowing native speakers to improve the copy.

The installer signing question is separate. The installer remains unsigned, the
release record says `signed: false`, and readers verify the published SHA-256
values.

## What gets translated

- Reader-facing sentences in `lang/{locale}.json`.
- The framework groups in `lang/{locale}/auth.php`, `pagination.php`,
  `passwords.php`, and `validation.php`.
- The packaged launcher catalogs in `packaging/launcher/lang/` in a later phase.
- The installer language strings in a later phase.

## What stays English

- Legal pages and the FAQ, including the FAQ inside Settings, until the owner
  explicitly approves localized legal text.
- Artisan command output that is operator-facing rather than reader-facing.
- Raw source, Suwayomi, passkey, and exception messages. The surrounding label is
  translated; the technical message is not.
- Progress notes stored by background jobs. The page's labels and surrounding
  copy are translated.
- Extension store names and URLs, manga titles, chapter names, scanlator names,
  package names, URLs, file paths, and source metadata.
- Installer messages that cmd.exe itself owns, such as `Access is denied.`

## Current architecture

- English is the source language.
- `lang/{locale}.json` is a sentence catalog. The key is the English sentence.
- English has no JSON file because its keys are already the copy.
- `lang/es.json` is currently the canonical translated catalog for parity checks.
- `App\Support\Locale` resolves the stored preference, session, browser header,
  `APP_LOCALE`, then English.
- `config/papyrus.php` lists the catalogued locales.
- `tests/Feature/Localization/CatalogParityTest.php` checks key parity and order,
  placeholders, plural branches, selectors, HTML fragments, edge spaces, BOM, and
  CRLF.
- `tests/Feature/Localization/SpanishCatalogTest.php` scans literal `__()` and
  `trans_choice()` calls in a curated set of reader-facing files.
- The packaged launcher has separate catalogs and its own locale resolution.

## Operating principles

1. **English is the source.** Translate the English meaning, not the Spanish
   draft word for word.
2. **The key is not renamed by a translator.** Renaming a key is an English copy
   change and must update every catalog in the same change.
3. **The maintainer owns the mechanics.** The native reviewer owns meaning, tone,
   and glossary decisions.
4. **Community contributions are JSON only.** Framework PHP files stay
   owner-maintained or come from a trusted upstream package. PHP translation files
   can execute code when tests include them.
5. **One locale at a time.** Do not open three new languages because three people
   offered help. Finish one reviewed surface first.
6. **English fallback is a feature.** A missing key must show English, never a raw
   key or an empty string.
7. **A locale is not native-reviewed until a named reviewer and date are recorded.**
8. **No paid platform in the first phases.** Use GitHub pull requests and labels.

## Roles

| Role | Responsibility |
| --- | --- |
| Maintainer | Owns the process, code, catalogs, CI, releases and final merge decision |
| Translator | Proposes JSON changes in a pull request |
| Native reviewer | Reviews meaning, tone, glossary and locale-specific grammar |
| Release reviewer | Runs the gates, checks coverage, credits the contributors and records the release |

One person may hold more than one role. If the translator reviews their own work,
record it as self-reviewed. Reserve the phrase independently reviewed for a second
native speaker who reviewed the translation.

## Phase plan

| Phase | Goal | Main work | Estimate | Exit condition |
| --- | --- | --- | --- | --- |
| 0 | Decide and prepare | Pilot locale, native reviewer, scope, glossary, coverage threshold, legal policy, licence wording | 1 to 2 days | Reviewer and glossary are named |
| 1 | Add guardrails | `l10n:check`, CI, generalized key scan, duplicate and encoding checks | 3 to 5 days | A broken catalog fails before the full suite |
| 2 | Document the workflow | Contribution guide, PR and issue templates, labels, CODEOWNERS, review checklist | 1 to 2 days | A contributor knows exactly what to submit |
| 3 | Pilot one locale | One scoped surface, native review, visual QA, fallback tests | 2 to 4 weeks | One reviewed locale surface is ready |
| 4 | Scale | More locales, coverage reporting, credits, release cadence | Ongoing | Multiple reviewed locales |
| 5 | Language-specific gates | RTL, complex plurals, regional variants, long strings, fonts | Before each new language family | The new locale passes its gates |

### Phase 0: Decisions and glossary

Deliverables:

- A named pilot locale and native reviewer.
- The first surface: auth, app shell, library, series page, reader labels, and the
  first-run tour.
- A glossary at `lang/glossary/{locale}.md` with approved terms and examples.
- A coverage threshold. Recommended: 100 percent for release-ready, 90 percent
  for a preview label, below 90 percent hidden from the selector.
- A legal and FAQ decision. Recommended: keep English until the owner approves a
  translated legal text.
- A licence statement. Contributions are accepted under the project MIT licence.
- A freeze on English copy for the pilot window.

Exit: the maintainer, reviewer, glossary, scope and threshold are written down.

### Phase 1: Guardrails and tooling

Deliverables:

- `php artisan l10n:check`, with a fast failure and a precise file and key.
- Checks for key parity and order, placeholders, plural branches, selectors, HTML
  fragments, edge spaces, empty values, BOM, CRLF, duplicate keys and the project
  dash rule.
- A coverage summary per locale.
- A generalized scan for literal `__()` and `trans_choice()` calls across
  `resources/views`, `app` and `routes`, with a dynamic-key allowlist.
- A Composer script and a CI step.
- Tests for the command itself, including a deliberately broken catalog.

Exit: a missing key, a changed placeholder, or a malformed catalog fails CI with
a message a contributor can act on.

### Phase 2: Contribution workflow

Deliverables:

- `docs/TRANSLATING.md`, this document.
- `.github/PULL_REQUEST_TEMPLATE/translation.md`.
- A new-locale issue template.
- Labels: `l10n`, `needs-native-review`, `locale:es`, `locale:fr`,
  `locale:pt-BR`.
- `CODEOWNERS` entries for `lang/` and `packaging/launcher/lang/`.
- Branch naming: `l10n/{locale}/{surface}`.
- A review checklist and a stated review turnaround.
- A contributor credit format.

Exit: a contributor can open one pull request with the right files and checks, and
the maintainer can review it without inventing a process.

### Phase 3: Pilot locale

Recommended pilot: Spanish, scoped to auth, app shell, library, series page, reader
labels, and the nine-step tour. Spanish already covers the broadest surface and is
the current terminology glossary.

Deliverables:

- A native review of the scoped surface.
- `l10n:check` and the localization test suite passing.
- Desktop and mobile screenshots for the shell, auth, library, series, reader,
  tour, validation errors, 404 and 500.
- Locale switch, browser negotiation, stored preference and English fallback
  tested.
- Review status recorded in `lang/README.md`: locale, reviewer, date, coverage,
  source commit.
- Release notes credit.

Exit: the scoped Spanish surface is native-reviewed and released. Do not expand to
the full catalog until this works.

### Phase 4: Scale and release

- Add one locale at a time.
- Require a native reviewer before a locale enters the selector.
- Add coverage to the release checklist.
- Credit translators in the changelog and release notes.
- Keep the locale list explicit in `config/papyrus.php` and `Locale::normalize`.
- Revisit Weblate or Crowdin only when at least two or three locales have steady
  contributors. Evaluate hosting cost, privacy, export quality, review control and
  lock-in before adopting one.

### Phase 5: Language-specific gates

- **RTL:** `dir="rtl"`, logical CSS properties, mirrored icons, font coverage,
  screenshots and a Playwright check.
- **Complex plurals:** Polish, Russian and Arabic need more CLDR categories than
  Spanish or French. Add locale-specific plural tests.
- **Regional variants:** decide whether `es-419`, `pt-PT`, `fr-CA` and similar
  tags reuse a catalog or need their own. `Locale::normalize` currently folds
  Spanish regional tags to `es` and deliberately does not fold `pt-PT` into
  `pt_BR`.
- **Long strings:** German and Finnish can overflow compact buttons and settings
  rows. Add long-string screenshot checks.
- **Non-Latin scripts:** verify font fallback in Edge, Chromium and the packaged
  launcher.

## Contributor workflow

1. Open or find a `locale:{code}` issue. State the locale, surface, native reviewer
   and whether the reviewer has agreed.
2. Fork the repository and create `l10n/{locale}/{surface}`.
3. Edit only `lang/{locale}.json` for app strings. Do not edit PHP framework
   groups unless the maintainer asks.
4. Run `php artisan l10n:check --locale={locale}`.
5. Run the localization tests and the full suite if the change is large.
6. Capture desktop and mobile screenshots for the changed surfaces.
7. Open a pull request using the translation template.
8. The maintainer checks mechanics and the native reviewer checks meaning.
9. Fix review comments in the same branch.
10. The maintainer merges, credits the contributor, and includes the locale in the
    next release.

### What a translation pull request may contain

- `lang/{locale}.json`
- `lang/glossary/{locale}.md`
- A screenshot set under a maintainer-approved evidence path
- A `lang/README.md` status update, if the maintainer asks

### What it must not contain

- Application code
- PHP framework catalog files from a community contributor
- Changes to legal pages or the FAQ
- Personal data, email addresses, promotional links or external URLs
- New HTML or JavaScript inside a translated value
- A change to an English key without updating every catalog

## Catalog format and rules

### Sentence keys

```json
{
    "Add to library": "Añadir a la biblioteca",
    ":count chapter|:count chapters": "{1} :count capítulo|[2,*] :count capítulos"
}
```

### Placeholders

Preserve `:name`, `:count`, `:max` and every other placeholder exactly. Do not
translate the placeholder name. The existing parity test compares the sorted
placeholder list for every key.

### Plurals and selectors

Preserve every `|` branch and every selector such as `{1}` or `[2,*]`. For a
language with more categories, add the correct branches and a locale-specific
test. Do not copy Spanish branches into a language with different plural rules.

### HTML and punctuation

Preserve markup fragments and edge spaces. A value that adds an HTML tag, a link,
or a script is rejected unless the English key already contains it. Blade escapes
normal `{{ }}` output, but raw output and component slots need explicit review.

### Encoding

- UTF-8 without a byte order mark.
- LF line endings.
- Four-space indentation in JSON.
- No em dashes or en dashes.
- No trailing whitespace.

### Key order

Keep the same key order as the canonical catalog. Order makes review diffs
readable and lets the parity test distinguish a missing key from a moved one.

## Native review

A native review means a named person who speaks the target language reviewed the
translated surface for meaning, tone, grammar, glossary and UI context. It does
not mean an AI review or a machine translation pass. A translator's own review is
recorded as self-reviewed; an independent review requires a second native speaker.

Record the review in `lang/README.md`:

| Locale | Code | Status | Reviewer | Reviewed | Coverage | Source commit |
| --- | --- | --- | --- | --- | --- | --- |
| Spanish | `es` | AI draft | none | none | 100 percent keys | current |
| French | `fr` | AI draft | none | none | 100 percent keys | current |
| Brazilian Portuguese | `pt_BR` | AI draft | none | none | 100 percent keys | current |

The table is the source of truth for the "native-reviewed" claim. Do not describe
a locale as native-reviewed until its row says so.

## Tooling

### `l10n:check`

`l10n:check` is the Phase 1 deliverable. It should fail before the full test suite.
This is the target shape, not an existing command:

```php
final class CheckTranslations extends Command
{
    protected $signature = 'l10n:check {--locale=*}';

    public function handle(): int
    {
        $source = $this->catalog('es');
        $locales = $this->option('locale') ?: ['es', 'fr', 'pt_BR'];
        $failed = false;

        foreach ($locales as $locale) {
            $catalog = $this->catalog($locale);

            foreach (array_keys($source) as $key) {
                if (! array_key_exists($key, $catalog)) {
                    $this->error("{$locale}: missing key: {$key}");
                    $failed = true;
                }
            }

            foreach ($catalog as $key => $value) {
                if ($this->placeholders($key) !== $this->placeholders($value)) {
                    $this->error("{$locale}: placeholder mismatch: {$key}");
                    $failed = true;
                }

                if (substr_count($key, '|') !== substr_count($value, '|')) {
                    $this->error("{$locale}: plural branch mismatch: {$key}");
                    $failed = true;
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $locale): array
    {
        return json_decode(
            (string) file_get_contents(lang_path("{$locale}.json")),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $value): array
    {
        preg_match_all('/:[A-Za-z_][A-Za-z0-9_]*/', $value, $matches);
        $placeholders = $matches[0];
        sort($placeholders);

        return $placeholders;
    }
}
```

The real command also needs selectors, markup, edge spaces, BOM, CRLF, empty
values, duplicate keys and coverage. Duplicate keys need a JSON tokenizer or a
small duplicate-key detector, because `json_decode` keeps only the last value.

### CI

```yaml
- name: Check translation catalogs
  run: php artisan l10n:check --locale=es --locale=fr --locale=pt_BR
```

Run this before the full suite. Keep `CatalogParityTest` as the release gate and
use the command as the fast contributor signal.

### Tests

Extend the existing localization suite:

```php
public function test_a_new_locale_mirrors_the_canonical_catalog(): void
{
    $canonical = $this->catalog('es');

    foreach (['fr', 'pt_BR'] as $locale) {
        $this->assertSame(
            array_keys($canonical),
            array_keys($this->catalog($locale)),
            "{$locale}.json must mirror the canonical key order",
        );
    }
}
```

Add tests for:

- missing and extra keys
- placeholder mismatch
- plural branch and selector mismatch
- HTML fragment mismatch
- BOM and CRLF
- empty value
- exact duplicate key
- a locale that is not catalogued
- English fallback

### Locale registration

```php
'locales' => [
    'supported' => ['en', 'es', 'fr', 'pt_BR'],
    'catalogued' => ['en', 'es', 'fr', 'pt_BR'],
    'fallback' => env('APP_FALLBACK_LOCALE', 'en'),
    'negotiate' => (bool) env('PAPYRUS_LOCALE_NEGOTIATION', true),
],
```

Adding a locale also requires:

- a branch in `Locale::normalize`
- a native name in `Locale::nativeName`
- a catalog and framework groups
- parity and locale tests
- a native review record
- selector and fallback QA

## Release and rollback

Translations ship with normal releases. There is no separate translation release
unless a locale fix is urgent.

Before release:

- `l10n:check` passes.
- `CatalogParityTest` passes.
- The locale is in `config/papyrus.php` only when it meets the coverage threshold.
- `lang/README.md` records the reviewer, date and source commit.
- Release notes credit the translator and reviewer.

Rollback:

- Revert the catalog commit.
- Or remove the locale from `supported` and `catalogued`.
- Or lower it to English fallback.
- No database migration is involved.

## Security and licensing

- Community contributions are limited to JSON catalogs and glossary text.
- Framework PHP files are owner-maintained because PHP can execute during tests
  and at runtime.
- Do not accept external URLs, scripts, tracking pixels or promotional text in a
  translated value.
- Review for personal data before merging.
- Contributions are accepted under the project MIT licence. The contribution
  guide should state that inbound contributions are licensed under MIT.
- No CLA is required for a one-person MIT project. If a DCO is adopted later,
  document it before requiring it.
- The maintainer has final say on tone, moderation and whether a locale remains in
  the selector.

## What can break

| Failure | Result | Guard |
| --- | --- | --- |
| Malformed JSON | 500 before a page renders | `JSON_THROW_ON_ERROR`, `l10n:check`, tests |
| Exact duplicate key | One sentence silently lost | Duplicate-key detector |
| Placeholder mismatch | Raw placeholder or wrong message | Parity test and checker |
| Plural branch mismatch | Wrong noun form or empty choice | Parity test and checker |
| HTML drift | Broken layout or unsafe markup | Markup comparison and review |
| BOM or CRLF | Diff noise or parser problems | Encoding checks |
| English key changed | Every catalog loses the key | Same-change rule and parity gate |
| Community PHP catalog | Code execution during tests | JSON-only contribution rule |
| Missing key | English fallback, which is acceptable | Keep fallback; fail if the key is raw |
| Long translation | Overflow in buttons and settings | Desktop and mobile screenshots |
| RTL without logical CSS | Broken spacing and direction | RTL gate before the first RTL locale |
| Wrong plural rules | Wrong grammar in complex locales | Locale-specific plural tests |
| AI draft called native-reviewed | False quality claim | `lang/README.md` status table |
| Legal copy translated without approval | Unreviewed legal meaning | Keep legal and FAQ English |
| Reviewer unavailable | Stale locale | One locale at a time; named reviewer first |
| Platform lock-in | Cost and export work | GitHub PRs first; evaluate a platform later |

## Risks

| Risk | Likelihood | Impact | Mitigation |
| --- | --- | --- | --- |
| Placeholder or plural mistake | High | Medium | Existing parity tests, checker, native review |
| English copy drift | High | Medium | Freeze window, same-change updates, coverage gate |
| Broken JSON or PHP | Medium | High | Encoding checks, owner-only PHP groups |
| Community PHP execution | Low | High | Accept JSON only from contributors |
| UI overflow | Medium | Medium | Screenshots at desktop and mobile widths |
| AI draft mistaken for native work | Medium | High | Review table and release wording |
| Reviewer bottleneck | High | Medium | One locale at a time, named reviewer first |
| Legal copy mistranslation | Low | High | Keep legal and FAQ English |
| Platform cost or lock-in | Medium | Medium | GitHub first, platform only after volume |

## Requirements before opening contributions

- A pilot locale and named native reviewer.
- A glossary, not just the AI draft.
- A frozen English source for the pilot.
- `l10n:check` and CI.
- The contribution guide, templates, labels and CODEOWNERS.
- A coverage threshold and a fallback rule.
- A review status table in `lang/README.md`.
- A licence and moderation statement.
- A release and rollback process.
- A decision on launcher and installer catalogs. Recommended: app first, launcher
  second, installer last.

## Decisions needed

1. Pilot locale and native reviewer.
2. App-only or app plus launcher for the first contribution.
3. Framework PHP groups: owner-maintained or trusted upstream.
4. Coverage threshold and preview policy.
5. Legal and FAQ stay English, or a separate approved project.
6. Credit format and whether a DCO is required.
7. When to evaluate Weblate or Crowdin.

## Definition of done for the first locale

- Key parity and order match the canonical catalog.
- Every placeholder, plural branch and selector matches.
- HTML fragments and edge spaces match.
- UTF-8 without BOM, LF line endings.
- No em dashes or en dashes.
- `l10n:check` passes.
- Localization tests pass.
- Desktop and mobile screenshots exist.
- Locale switch, browser negotiation and English fallback are tested.
- A named native reviewer and date are recorded.
- Release notes credit the translator and reviewer.

## References

- `lang/README.md` for the current catalog status and guidelines.
- `tests/Feature/Localization/CatalogParityTest.php` for the parity rules.
- `tests/Feature/Localization/SpanishCatalogTest.php` for the key scanner.
- `app/Support/Locale.php` for resolution and fallback.
- `config/papyrus.php` for the catalogued locale list.
- `README.md` for the project overview.
