<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every literal `__('group.key')` reference in views, app and routes must
 * resolve in lang/en-US (the single source of truth). A missing key renders
 * the raw dotted string to users (e.g. an "equipment.serial" table header),
 * which neither the parity nor the drift test can see.
 */
final class TranslationReferenceIntegrityTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    public function test_every_literal_translation_reference_resolves_in_english(): void
    {
        $existing = $this->englishKeys();
        $missing = [];

        foreach ($this->phpFiles() as $file) {
            $contents = (string) file_get_contents($file);
            if (! preg_match_all("/__\\(\\s*'([a-zA-Z0-9_.]+)'\\s*\\)|__\\(\\s*\"([a-zA-Z0-9_.]+)\"\\s*\\)/", $contents, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $key = $match[1] !== '' ? $match[1] : $match[2];
                if (! isset($existing[$key])) {
                    $missing[] = $key.' <- '.str_replace(self::ROOT.'/', '', $file);
                }
            }
        }

        sort($missing);
        $this->assertSame([], $missing, 'Unresolved translation references ('.count($missing)."):\n".implode("\n", array_slice($missing, 0, 40)));
    }

    /**
     * @return array<string, true>
     */
    private function englishKeys(): array
    {
        $keys = [];

        foreach (glob(self::ROOT.'/lang/en-US/*.php') ?: [] as $file) {
            $group = basename($file, '.php');
            /** @var array<string, mixed> $translations */
            $translations = require $file;
            $this->flatten($translations, $group, $keys);
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $translations
     * @param  array<string, true>  $keys
     */
    private function flatten(array $translations, string $prefix, array &$keys): void
    {
        foreach ($translations as $key => $value) {
            $path = $prefix.'.'.$key;
            if (is_array($value)) {
                $this->flatten($value, $path, $keys);
            } else {
                $keys[$path] = true;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function phpFiles(): array
    {
        $files = [];

        foreach (['resources/views', 'app', 'routes'] as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(self::ROOT.'/'.$directory)
            );

            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                // Vendored upstream views (Swagger UI) are not owned by locale files.
                if (str_contains($file->getPathname(), '/resources/views/vendor/')) {
                    continue;
                }
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
