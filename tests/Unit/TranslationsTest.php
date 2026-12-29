<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use Codeception\Test\Unit;
use Symfony\Component\Yaml\Yaml;

/** That no text is missing is checked by App\Tests\Support\StrictTranslator in all other tests. */
final class TranslationsTest extends Unit
{
    public function testPlaceholdersAreTheSame(): void
    {
        $files = glob(\dirname(__DIR__, 2).'/translations/*.yaml') ?: [];
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            foreach (Yaml::parseFile($file) as $id => $text) {
                $this->assertNotSame('', trim((string) $text), "$id in $file");
                $this->assertSame(self::placeholders($id), self::placeholders($text), "$id in $file");
            }
        }
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/\{\{ \w+ \}\}|\{\w+\}|%\w+%/', $text, $matches);
        sort($matches[0]);

        return $matches[0];
    }
}
