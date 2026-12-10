<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `lang/en-US` is the single source of truth. Every other locale must mirror its
 * file/key structure exactly. Code may still use legacy Portuguese lookup keys,
 * but the authoritative translation values/structure come from en-US.
 */
final class TranslationKeyParityTest extends TestCase
{
    private const LANG_ROOT = __DIR__.'/../../../lang';

    private const REFERENCE = 'en-US';

    /**
     * @return array<string, array{0: string}>
     */
    public static function localeProvider(): array
    {
        $locales = [];

        foreach (glob(self::LANG_ROOT.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $locale = basename($dir);

            if ($locale === self::REFERENCE) {
                continue;
            }

            $locales[$locale] = [$locale];
        }

        return $locales;
    }

    #[DataProvider('localeProvider')]
    public function test_no_translation_file_exists_without_an_english_original(string $locale): void
    {
        $extra = array_diff(self::files($locale), self::files(self::REFERENCE));

        $this->assertSame([], $extra, "lang/{$locale} has file(s) not present in lang/en-US: ".implode(', ', $extra));
    }

    #[DataProvider('localeProvider')]
    public function test_every_locale_has_all_english_source_files(string $locale): void
    {
        $missing = array_diff(self::files(self::REFERENCE), self::files($locale));

        $this->assertSame([], $missing, "lang/{$locale} is missing file(s) present in lang/en-US: ".implode(', ', $missing));
    }

    #[DataProvider('localeProvider')]
    public function test_every_translated_key_exists_in_the_english_source(string $locale): void
    {
        $stale = array_diff(self::keys($locale), self::keys(self::REFERENCE));

        $this->assertSame([], $stale, "lang/{$locale} has key(s) not present in lang/en-US: ".implode(', ', array_slice($stale, 0, 10)));
    }

    #[DataProvider('localeProvider')]
    public function test_every_locale_is_key_complete(string $locale): void
    {
        $missing = array_diff(self::keys(self::REFERENCE), self::keys($locale));

        $this->assertSame([], $missing, "lang/{$locale} is missing ".count($missing).' key(s) defined by lang/en-US: '.implode(', ', array_slice($missing, 0, 10)));
    }

    /**
     * @return list<string>
     */
    private static function files(string $locale): array
    {
        return array_values(array_map(static fn (string $path): string => basename($path), glob(self::LANG_ROOT.'/'.$locale.'/*.php') ?: []));
    }

    /**
     * @return list<string>
     */
    private static function keys(string $locale): array
    {
        $keys = [];

        foreach (self::files($locale) as $file) {
            /** @var array<mixed> $group */
            $group = require self::LANG_ROOT.'/'.$locale.'/'.$file;

            foreach (self::flatten($group) as $key) {
                $keys[] = $file.' '.$key;
            }
        }

        return $keys;
    }

    /**
     * @param  array<array-key, mixed>  $array
     * @return list<string>
     */
    private static function flatten(array $array, string $prefix = ''): array
    {
        $keys = [];

        foreach ($array as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $keys = array_merge($keys, self::flatten($value, $path));

                continue;
            }

            $keys[] = $path;
        }

        return $keys;
    }
}
