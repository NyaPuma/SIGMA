<?php

declare(strict_types=1);

/**
 * Shared i18n helpers for the translation gates.
 *
 * `lang/en-US` is the single source of truth. `classifyValue()` labels a translated
 * string against the English source (`en-US`) and the Portuguese-language corpus
 * (`pt-PT`, an ordinary target locale used to detect leftover Portuguese values).
 * Lookup keys are English semantic slugs in every locale file. The categories are:
 *
 * - `ok`            translated normally / intentionally identical (see allowlist)
 * - `formato`       format/placeholder-only string (dates, `:count`, filenames)
 * - `falta`         empty value
 * - `portugues`     value still in Portuguese source text (untranslated)
 * - `ingles`        value still in English source text (untranslated, non-English locale)
 * - `placeholder`   placeholder tokens do not match the English source
 *
 * `pendingCategories()` lists categories the committed gate enforces.
 */
function loadLangDir(string $dir): array
{
    $values = [];

    foreach (glob($dir.'/*.php') ?: [] as $file) {
        $group = basename($file, '.php');
        $data = require $file;

        if (! is_array($data)) {
            continue;
        }

        foreach (flattenLangArray($data) as $key => $value) {
            $values[$group.'.'.$key] = $value;
        }
    }

    return $values;
}

/**
 * @return array<string, string>
 */
function flattenLangArray(array $data, string $prefix = ''): array
{
    $flat = [];

    foreach ($data as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

        if (is_array($value)) {
            $flat += flattenLangArray($value, $path);
        } elseif (is_string($value)) {
            $flat[$path] = $value;
        }
    }

    return $flat;
}

function normalizeI18nValue(?string $text): string
{
    return trim(preg_replace('/\s+/u', ' ', mb_strtolower((string) $text)) ?? '');
}

/**
 * @return list<string>
 */
function i18nPlaceholders(?string $text): array
{
    preg_match_all('/(?<![\\p{L}\\p{N}]):[A-Za-z_][A-Za-z0-9_]*/u', (string) $text, $m);

    $values = array_values(array_unique($m[0]));
    sort($values);

    return $values;
}

/**
 * @return array<string, array<string, string>>
 */
function i18nIdentityAllowlist(): array
{
    static $allow = null;
    if ($allow !== null) {
        return $allow;
    }

    $path = __DIR__.'/tests/Support/i18n_identity_allowlist.php';
    $allow = is_file($path) ? (require $path) : [];

    return is_array($allow) ? $allow : [];
}

function isAllowedI18nIdentity(string $locale, string $key, string $value, ?string $source = null): bool
{
    $allow = i18nIdentityAllowlist();
    $allowedLocales = $allow[$key] ?? null;
    if (! is_array($allowedLocales)) {
        return false;
    }
    $reason = $allowedLocales[$locale] ?? $allowedLocales['*'] ?? null;

    return is_string($reason) && $reason !== '';
}

/**
 * Whether a value is evidence of untranslated content when it matches another
 * language: a phrase (2+ words) always is; a single word is a shared term
 * unless the locale is written in a non-Latin script and the value is Latin.
 */
function i18nIdentityIsSuspicious(string $locale, string $value): bool
{
    $words = preg_split('/\s+/u', trim($value)) ?: [];

    if (count(array_filter($words, static fn (string $w): bool => $w !== '')) >= 2) {
        return true;
    }

    $nonLatinLocales = ['ar', 'he', 'fa', 'ja', 'ko', 'zh', 'hi', 'th', 'ru', 'uk', 'bg', 'mk', 'sr', 'be', 'el', 'ka', 'hy'];
    $expectsNonLatin = in_array(strtolower(explode('-', $locale)[0]), $nonLatinLocales, true);

    return $expectsNonLatin && preg_match('/\p{Latin}/u', $value) === 1;
}

function classifyValue(string $locale, ?string $pt, ?string $en, string $value, string $key = ''): string
{
    $nv = normalizeI18nValue($value);

    if ($nv === '') {
        return 'falta';
    }

    if (preg_match('/^\P{L}*$/u', $value) || preg_match('/^[:%][\p{L}\p{N}_\-.]+$/u', $value)) {
        return 'formato';
    }

    $enNorm = $en !== null ? normalizeI18nValue($en) : null;
    $ptNorm = $pt !== null ? normalizeI18nValue($pt) : null;

    // Placeholder integrity against English source.
    if ($en !== null && i18nPlaceholders($en) !== i18nPlaceholders($value)) {
        return 'placeholder';
    }

    $isEnglishLocale = str_starts_with($locale, 'en-');
    $isPortugueseLocale = str_starts_with($locale, 'pt-');

    // English locales: must not fall back to Portuguese source text.
    if ($isEnglishLocale) {
        if ($ptNorm !== null && $nv === $ptNorm && $enNorm !== $ptNorm && i18nIdentityIsSuspicious($locale, $value)) {
            return ($key !== '' && isAllowedI18nIdentity($locale, $key, $value, $pt)) ? 'ok' : 'portugues';
        }

        return 'ok';
    }

    // Portuguese locales: must not accidentally show raw English when PT source exists differently.
    if ($isPortugueseLocale) {
        if ($enNorm !== null && $nv === $enNorm && $ptNorm !== $enNorm && i18nIdentityIsSuspicious($locale, $value)) {
            return 'ingles';
        }

        return 'ok';
    }

    // Non-en/non-pt locales.
    if ($ptNorm !== null && $nv === $ptNorm && $enNorm !== $ptNorm && i18nIdentityIsSuspicious($locale, $value)) {
        if ($key !== '' && isAllowedI18nIdentity($locale, $key, $value, $pt)) {
            return 'ok';
        }

        return 'portugues';
    }

    if ($enNorm !== null && $nv === $enNorm && $ptNorm !== $enNorm && i18nIdentityIsSuspicious($locale, $value)) {
        if ($key !== '' && isAllowedI18nIdentity($locale, $key, $value, $en)) {
            return 'ok';
        }

        return 'ingles';
    }

    return 'ok';
}

/**
 * @return list<string>
 */
function pendingCategories(): array
{
    return ['falta', 'portugues', 'placeholder'];
}

function oneLine(string $value): string
{
    return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
}
