<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
* sprintf() throws exceptions since PHP 8, if a translation has unknown or too many placeholders
*/
final class LanguageTest extends TestCase
{
    public static function languages(): iterable
    {
        foreach (glob(__DIR__ . '/../../lang/*.inc.php') as $file) {
            yield basename($file, '.inc.php') => [$file];
        }
    }

    #[DataProvider('languages')]
    public function testPlaceholders(string $file): void
    {
        global $g_lang_table;
        $g_lang_table = [];
        ob_start();
        require $file;
        ob_end_clean();

        $wrong = [];
        foreach ($g_lang_table as $text => $translation) {
            $text = (string)$text;
            $translation = preg_replace('/\|.*/', '', (string)$translation);
            if ($translation === '' || !str_contains($text, '%') || str_contains($text, '|strftime')) {
                continue;
            }
            $count = preg_match_all('/%(?!%)/', str_replace('%%', '', preg_replace('/\|.*/', '', $text)));
            try {
                sprintf($translation, ...array_fill(0, $count, '1'));
            } catch (Error $e) {
                $wrong[] = "$text => $translation: " . $e->getMessage();
            }
        }
        $this->assertSame([], $wrong);
    }
}
