<?php

declare(strict_types=1);

require_once __DIR__.'/../../../lib-i18n.php';

$root = dirname(__DIR__, 3);
$lang = $root.'/lang';
$reference = 'en-US';
$english = loadLangDir($lang.'/'.$reference);
$portuguese = loadLangDir($lang.'/pt-PT');
$refKeys = array_keys($english);
sort($refKeys);

$locales = [];
foreach (glob($lang.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $locale = basename($dir);
    if ($locale === $reference) {
        continue;
    }
    $locales[] = $locale;
}
sort($locales);

$rows = [];
$hasFailure = false;
foreach ($locales as $locale) {
    $values = loadLangDir($lang.'/'.$locale);
    $keys = array_keys($values);
    $missing = array_values(array_diff($refKeys, $keys));
    $extra = array_values(array_diff($keys, $refKeys));
    $empty = 0;
    $enLeak = 0;
    $ptLeak = 0;
    $placeholder = 0;
    $identicalAllowed = 0;
    $suspicious = 0;

    foreach ($refKeys as $key) {
        if (! array_key_exists($key, $values)) {
            continue;
        }
        $value = $values[$key];
        $kind = classifyValue($locale, $portuguese[$key] ?? null, $english[$key] ?? null, $value, $key);
        if ($kind === 'falta' || (is_string($value) && trim($value) === '')) {
            $empty++;
        } elseif ($kind === 'ingles') {
            $enLeak++;
        } elseif ($kind === 'portugues') {
            $ptLeak++;
        } elseif ($kind === 'placeholder') {
            $placeholder++;
        }

        if (! str_starts_with($locale, 'en-') && ! str_starts_with($locale, 'pt-')) {
            $enVal = $english[$key] ?? null;
            $ptVal = $portuguese[$key] ?? null;
            if ($enVal !== null && normalizeI18nValue($value) === normalizeI18nValue($enVal) && normalizeI18nValue($enVal) !== normalizeI18nValue((string) $ptVal)) {
                if (isAllowedI18nIdentity($locale, $key, $value, $enVal)) {
                    $identicalAllowed++;
                }
            }
        }

        // suspicious: replacement char / obvious mojibake markers
        if (str_contains($value, "\u{FFFD}") || preg_match('/[ÃÂâ][\x80-\xBF]/u', $value)) {
            $suspicious++;
        }
    }

    $coverage = count($refKeys) === 0 ? 100.0 : round(((count($refKeys) - count($missing)) / count($refKeys)) * 100, 2);
    $status = (count($missing) === 0 && count($extra) === 0 && $empty === 0 && $ptLeak === 0 && $placeholder === 0 && $enLeak === 0 && $suspicious === 0) ? 'PASS' : 'FAIL';
    if ($status === 'FAIL') {
        $hasFailure = true;
    }

    $rows[] = [
        'locale' => $locale,
        'expected' => count($refKeys),
        'existing' => count($keys),
        'missing' => count($missing),
        'extra' => count($extra),
        'empty' => $empty,
        'english_leakage' => $enLeak,
        'portuguese_leakage' => $ptLeak,
        'placeholder_mismatch' => $placeholder,
        'suspicious' => $suspicious,
        'approved_identity_exceptions' => $identicalAllowed,
        'coverage_percent' => $coverage,
        'status' => $status,
    ];
}

echo str_pad('LOCALE', 8).' '.str_pad('EXP', 5).' '.str_pad('EXT', 5).' '.str_pad('MISS', 5).' '.str_pad('EXTRA', 5).' '.str_pad('EMPTY', 5).' '.str_pad('EN', 5).' '.str_pad('PT', 5).' '.str_pad('PH', 5).' '.str_pad('SUSP', 5).' '.str_pad('ALLOW', 5).' '.str_pad('COV%', 7)." STATUS\n";
foreach ($rows as $r) {
    echo str_pad($r['locale'], 8).' '.str_pad((string) $r['expected'], 5).' '.str_pad((string) $r['existing'], 5).' '.str_pad((string) $r['missing'], 5).' '.str_pad((string) $r['extra'], 5).' '.str_pad((string) $r['empty'], 5).' '.str_pad((string) $r['english_leakage'], 5).' '.str_pad((string) $r['portuguese_leakage'], 5).' '.str_pad((string) $r['placeholder_mismatch'], 5).' '.str_pad((string) $r['suspicious'], 5).' '.str_pad((string) $r['approved_identity_exceptions'], 5).' '.str_pad((string) $r['coverage_percent'], 7).' '.$r['status']."\n";
}

$out = $root.'/docs/i18n/review/audit_locales.json';
@mkdir(dirname($out), 0777, true);
file_put_contents($out, json_encode(['reference' => $reference, 'locales' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
echo "\nSaved: {$out}\n";
exit($hasFailure ? 1 : 0);
