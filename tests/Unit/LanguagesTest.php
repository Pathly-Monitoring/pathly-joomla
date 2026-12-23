<?php

namespace Pathly\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every language file of the package has the same keys, the same placeholders,
 * and nothing is left of the old assistant name.
 */
final class LanguagesTest extends TestCase
{
    private const LANGUAGES = ['en-GB', 'fr-FR', 'es-ES', 'de-DE', 'it-IT', 'pt-BR'];

    private const ROOT = __DIR__ . '/../../src';

    /** @return array<string, array{0: string}> */
    public function files(): array
    {
        $out = [];
        $patterns = ['/language/en-GB/*.ini', '/modules/*/language/en-GB/*.ini', '/plugins/*/*/language/en-GB/*.ini'];
        foreach ($patterns as $pattern) {
            foreach (glob(self::ROOT . $pattern) as $en) {
                $out[basename($en)] = [$en];
            }
        }

        return $out;
    }

    private static function read(string $path): array
    {
        self::assertFileExists($path);
        $keys = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
            if ($line === '' || $line[0] === ';') {
                continue;
            }
            self::assertSame(1, preg_match('/^([A-Z0-9_]+)="([^"]*)"$/', $line, $m), 'bad line: ' . $line);
            $keys[$m[1]] = $m[2];
        }

        return $keys;
    }

    /** @dataProvider files */
    public function testEveryLanguageHasTheSameKeys(string $en): void
    {
        $reference = self::read($en);
        $this->assertNotEmpty($reference);
        foreach (self::LANGUAGES as $language) {
            $path = str_replace('/en-GB/', '/' . $language . '/', $en);
            $keys = self::read($path);
            $this->assertSame([], array_diff_key($reference, $keys), $language . ': missing keys in ' . basename($path));
            $this->assertSame([], array_diff_key($keys, $reference), $language . ': unused keys in ' . basename($path));
            foreach ($reference as $key => $text) {
                $this->assertSame(
                    preg_match_all('/%[sd]/', $text),
                    preg_match_all('/%[sd]/', $keys[$key]),
                    $language . ': placeholders of ' . $key
                );
                $this->assertStringNotContainsStringIgnoringCase('lumi', $keys[$key], $language . ': ' . $key);
                $this->assertNotSame('', trim($keys[$key]), $language . ': ' . $key);
            }
        }
    }

    public function testThePackageListsEveryLanguage(): void
    {
        $xml = (string) file_get_contents(self::ROOT . '/pkg_pathly.xml');
        foreach (self::LANGUAGES as $language) {
            $this->assertStringContainsString('<language tag="' . $language . '">', $xml);
        }
    }
}
