<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\ControlPanel;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Tests\TestCase;

final class TranslationsTest extends TestCase
{
    #[Test]
    public function the_utility_speaks_dutch_in_php_and_reaches_the_control_panels_javascript(): void
    {
        app()->setLocale('nl');

        $this->assertSame('Cache-afhankelijkheden', __('Cache dependencies'));

        // Statamic hands the Control Panel's JavaScript this same set, which is
        // where the Vue page's __() calls look their strings up.
        $this->assertSame('Opzoeken', app('translator')->toJson()['*.Look up'] ?? null);
    }

    #[Test]
    public function english_stays_as_written(): void
    {
        app()->setLocale('en');

        $this->assertSame('Cache dependencies', __('Cache dependencies'));
    }

    #[Test]
    public function every_string_the_page_shows_has_a_dutch_translation(): void
    {
        $dutch = json_decode((string) file_get_contents(__DIR__.'/../../resources/lang/nl.json'), true, flags: JSON_THROW_ON_ERROR);

        $missing = array_values(array_filter(
            $this->stringsIn(__DIR__.'/../../resources/js/pages/Overview.vue'),
            fn (string $string): bool => ! array_key_exists($string, $dutch),
        ));

        $this->assertSame([], $missing, 'Add these to resources/lang/nl.json.');
    }

    /**
     * Every literal handed to __() or plural(), and the labels of the kinds map.
     *
     * @return list<string>
     */
    private function stringsIn(string $file): array
    {
        $source = (string) file_get_contents($file);
        $strings = [];

        preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $single);
        preg_match_all("/plural\\([^,]+,\\s*'((?:[^'\\\\]|\\\\.)*)',\\s*'((?:[^'\\\\]|\\\\.)*)'/", $source, $plural);
        preg_match_all("/\\?\\s*__\\('((?:[^'\\\\]|\\\\.)*)'\\)\\s*:\\s*__\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $source, $either);
        preg_match("/const kinds = \\{(.*?)\\};/s", $source, $kinds);
        preg_match_all("/:\\s*'([^']+)'/", $kinds[1] ?? '', $kindLabels);

        foreach ([...$single[1], ...$plural[1], ...$plural[2], ...$either[1], ...$either[2], ...$kindLabels[1]] as $string) {
            $strings[] = str_replace("\\'", "'", $string);
        }

        return array_values(array_unique($strings));
    }
}
