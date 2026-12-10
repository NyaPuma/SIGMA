<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../lib-i18n.php';

/**
 * Gates translation quality against the single source of truth: lang/en-US.
 *
 * It catches missing/empty values, leftover Portuguese source text, and broken
 * placeholders. Identical-to-English is reported separately (allowed only via
 * explicit allowlist in tests/Support/i18n_identity_allowlist.php) so real
 * untranslated strings do not slip through silently.
 */
final class TranslationDriftTest extends TestCase
{
    private const LANG_ROOT = __DIR__.'/../../../lang';

    private const REFERENCE = 'en-US';

    public function test_no_locale_has_pending_translation_values(): void
    {
        $english = loadLangDir(self::LANG_ROOT.'/'.self::REFERENCE);
        $portuguese = loadLangDir(self::LANG_ROOT.'/pt-PT');
        $offences = [];

        foreach (self::localeDirs() as $locale) {
            foreach (loadLangDir(self::LANG_ROOT.'/'.$locale) as $key => $value) {
                $kind = classifyValue($locale, $portuguese[$key] ?? null, $english[$key] ?? null, $value, $key);

                if (! in_array($kind, pendingCategories(), true)) {
                    continue;
                }

                $offences[] = "{$locale}/{$key} [{$kind}]: ".oneLine($value);
            }
        }

        $this->assertSame([], $offences, 'Pending translation values ('.count($offences)."). First 40:\n".implode("\n", array_slice($offences, 0, 40)));
    }

    public function test_non_english_locales_do_not_copy_english_without_allowlist(): void
    {
        $english = loadLangDir(self::LANG_ROOT.'/'.self::REFERENCE);
        $portuguese = loadLangDir(self::LANG_ROOT.'/pt-PT');
        $offences = [];

        foreach (self::localeDirs() as $locale) {
            if (str_starts_with($locale, 'en-') || str_starts_with($locale, 'pt-')) {
                continue;
            }

            foreach (loadLangDir(self::LANG_ROOT.'/'.$locale) as $key => $value) {
                $kind = classifyValue($locale, $portuguese[$key] ?? null, $english[$key] ?? null, $value, $key);
                if ($kind === 'ingles') {
                    $offences[] = "{$locale}/{$key}: ".oneLine($value);
                }
            }
        }

        $this->assertSame([], $offences, 'Values identical to en-US without allowlist ('.count($offences)."). First 40:\n".implode("\n", array_slice($offences, 0, 40)));
    }

    /**
     * @return list<string>
     */
    private static function localeDirs(): array
    {
        $locales = [];

        foreach (glob(self::LANG_ROOT.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $locale = basename($dir);
            if ($locale === self::REFERENCE) {
                continue;
            }
            $locales[] = $locale;
        }

        sort($locales);

        return $locales;
    }
}
