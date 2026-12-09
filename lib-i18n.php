<?php

declare(strict_types=1);

/**
 * Shared i18n helpers for the translation gates.
 *
 * `classifyValue()` labels a translated string against the Portuguese source
 * (`pt-PT`) and the English pivot (`en-GB`). The categories are:
 *
 * - `ok`          translated normally
 * - `formato`     format/placeholder-only string (dates, `:count`, filenames)
 * - `internacional` internationally shared term (acronyms, product names)
 * - `europeu`     term kept in its European form (pt-PT/pt-BR overlap)
 * - `falta`       empty value
 * - `portugues`   value still in Portuguese
 * - `ingles`      value still in English
 * - `escrita`     non-Latin locale written in Latin script
 *
 * `pendingCategories()` lists the categories the committed gate enforces.
 * The remaining ones are repaired in campaigns (see docs/i18n-progress.md),
 * so they are not enforced here until those locales are complete.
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

function classifyValue(string $locale, ?string $pt, ?string $en, string $value): string
{
    $normalize = static fn (?string $text): string => trim(preg_replace('/\s+/u', ' ', mb_strtolower((string) $text)) ?? '');

    if ($normalize($value) === '') {
        return 'falta';
    }

    if (preg_match('/^\P{L}*$/u', $value) || preg_match('/^[:%][\p{L}\p{N}_-]+$/u', $value)) {
        return 'formato';
    }

    if ($pt !== null && $en !== null && $normalize($pt) === $normalize($en)) {
        return 'ok';
    }

    if ($pt !== null && $normalize($value) === $normalize($pt)) {
        return 'portugues';
    }

    if ($en !== null && $normalize($value) === $normalize($en)) {
        return 'ingles';
    }

    return 'ok';
}

/**
 * @return list<string>
 */
function pendingCategories(): array
{
    return ['falta'];
}

function oneLine(string $value): string
{
    return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
}
