<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Streber\Tools\SourceFiles;

require_once __DIR__ . '/../../tools/SourceFiles.php';

/** Classes are loaded automatically, files with functions and constants are not */
final class AutoloadTest extends TestCase
{
    private static SourceFiles $files;

    public static function setUpBeforeClass(): void
    {
        self::$files = new SourceFiles(dirname(__DIR__, 2) . '/src');
    }

    public function testClassMapIsUpToDate(): void
    {
        $map = require dirname(__DIR__, 2) . '/src/std/class_map.inc.php';
        self::assertGreaterThan(250, count($map));
        self::assertSame(self::$files->getClassMap(), $map, 'Run "composer classmap"');
    }

    public function testNamesOfClassesHaveTheRightCase(): void
    {
        self::assertSame([], self::$files->findWrongCase());
    }

    public function testFilesWithFunctionsAreIncluded(): void
    {
        self::assertSame([], self::$files->findMissingRequires());
    }

    public function testNothingIsIncludedInVain(): void
    {
        self::assertSame([], self::$files->findNeedlessRequires());
    }

    /** the check itself has to notice what is missing */
    public function testCheckFindsMistakes(): void
    {
        $dir = sys_get_temp_dir() . '/streber_' . bin2hex(random_bytes(6));
        mkdir($dir . '/src', 0777, true);
        mkdir($dir . '/public');
        $sources = [
            'public/index.php' => '<?php require_once(confGet("DIR_STREBER") . "core.inc.php");',
            'src/core.inc.php' => '<?php function core() {}',
            'src/tools.inc.php' => '<?php define("SIZE", 1); function tool() {} class Tool { function core2() {} }',
            'src/item.inc.php' => '<?php class Item {}',
            'src/good.inc.php' => '<?php function good() { require_once(confGet("DIR_STREBER") . "tools.inc.php"); core(); tool(); return SIZE; }',
            'src/bad.inc.php' => "<?php\nrequire_once(confGet('DIR_STREBER') . 'item.inc.php');\nfunction a() { require_once(confGet('DIR_STREBER') . 'tools.inc.php'); }\nfunction b() { \$x->tool(); tool(); return new item(); }",
        ];
        try {
            foreach ($sources as $path => $code) {
                file_put_contents("$dir/$path", $code);
            }
            $files = new SourceFiles("$dir/src");
            self::assertSame(['Item' => 'item.inc.php', 'Tool' => 'tools.inc.php'], $files->getClassMap());
            self::assertSame(['bad.inc.php:4 uses tool of tools.inc.php'], $files->findMissingRequires());
            self::assertSame(['bad.inc.php:2 includes item.inc.php'], $files->findNeedlessRequires());
            self::assertSame(['bad.inc.php:4 item instead of Item'], $files->findWrongCase());
        } finally {
            foreach (array_keys($sources) as $path) {
                @unlink("$dir/$path");
            }
            rmdir("$dir/src");
            rmdir("$dir/public");
            rmdir($dir);
        }
    }
}
