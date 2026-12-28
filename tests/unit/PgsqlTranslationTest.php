<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if (!function_exists('startedIndexPhp')) {
    function startedIndexPhp() {}
}
require_once __DIR__ . '/../../src/db/db_pgsql_class.php';

final class PgsqlTranslationTest extends TestCase
{
    private sql_class $db;

    protected function setUp(): void
    {
        $this->db = new sql_class();
        $text = ['type' => 'text', 'serial' => false];
        (new ReflectionProperty(sql_class::class, 'columns'))->setValue($this->db, ['task' => [
            'id'        => ['type' => 'integer', 'serial' => false],
            'name'      => $text,
            'prio'      => ['type' => 'smallint', 'serial' => false],
            'factor'    => ['type' => 'double precision', 'serial' => false],
            'closed'    => ['type' => 'date', 'serial' => false],
            'modified'  => ['type' => 'timestamp without time zone', 'serial' => false],
        ], 'item' => [
            'id'        => ['type' => 'integer', 'serial' => true],
            'name'      => $text,
        ]]);
    }

    #[DataProvider('queries')]
    public function testTranslate(string $mysql, string $expected): void
    {
        $normalize = static fn(string $s): string => trim(preg_replace('/\s+/', ' ', $s));
        self::assertSame($expected, $normalize($this->db->translate($mysql)));
    }

    public static function queries(): array
    {
        return [
            'double quoted string' => ['SELECT * FROM t WHERE a = "x\'y"', "SELECT * FROM t WHERE a = 'x''y'"],
            'escaped quote'     => ["SELECT * FROM t WHERE a = 'x\\' OR 1=1 --'", "SELECT * FROM t WHERE a = 'x'' OR 1=1 --'"],
            'escaped backslash' => ["SELECT * FROM t WHERE a = 'x\\\\' AND b = 1", "SELECT * FROM t WHERE a = 'x\\' AND b = 1"],
            'identifier'        => ['SELECT `order` FROM `t`', 'SELECT "order" FROM "t"'],
            'comment'           => ['SELECT a /* it\'s */ FROM t', 'SELECT a FROM t'],
            'limit with offset' => ['SELECT a FROM t LIMIT 20,10', 'SELECT a FROM t LIMIT 10 OFFSET 20'],
            'limit'             => ['SELECT a FROM t LIMIT 10', 'SELECT a FROM t LIMIT 10'],
            'where 1'           => ['SELECT a FROM t WHERE 1 AND b = 1', 'SELECT a FROM t WHERE TRUE AND b = 1'],
            'where 1 at end'    => ['SELECT a FROM t WHERE 1', 'SELECT a FROM t WHERE TRUE'],
            'zero date'         => ["SELECT a FROM t WHERE d > '0000-00-00 00:00:00'", "SELECT a FROM t WHERE d > '-infinity'"],
            'fulltext'          => ["SELECT a FROM t WHERE MATCH (t.a,t.b) AGAINST ('foo*' IN BOOLEAN MODE) AND c=1", "SELECT a FROM t WHERE streber_match('foo*',t.a,t.b) AND c=1"],
            'fulltext nested'   => ["SELECT a FROM t WHERE (MATCH (a) AGAINST ('foo*')) AND c=1", "SELECT a FROM t WHERE ( streber_match('foo*',a) ) AND c=1"],
            'update values'     => [
                "UPDATE task SET name='', prio='', factor='1.5', closed='', modified='2026-01-02 03:04:05' WHERE id=7",
                "UPDATE task SET name='', prio=0, factor='1.5', closed='-infinity', modified='2026-01-02 03:04:05' WHERE id=7",
            ],
            'numbers in range'  => ["UPDATE task SET prio='99999' WHERE id=1", 'UPDATE task SET prio=32767 WHERE id=1'],
            'text keeps zero date' => ["UPDATE task SET name='0000-00-00' WHERE id=1", "UPDATE task SET name='0000-00-00' WHERE id=1"],
            'insert'            => [
                "INSERT INTO task (id, name, closed) VALUES('3', 'a, (b)', '0000-00-00')",
                "INSERT INTO \"task\" (\"id\", \"name\", \"closed\") VALUES (3, 'a, (b)', '-infinity') RETURNING id",
            ],
            'insert generates id' => ["INSERT INTO item (id, name) VALUES('0', 'x')", "INSERT INTO \"item\" (\"id\", \"name\") VALUES (DEFAULT, 'x') RETURNING id"],
            'insert ignore'     => ["INSERT IGNORE into task (id) VALUES(1)", 'INSERT INTO "task" ("id") VALUES (1) ON CONFLICT DO NOTHING RETURNING id'],
        ];
    }

    #[DataProvider('values')]
    public function testValuesNeverBecomePartOfTheQuery(string $value): void
    {
        $sql = $this->db->translate('SELECT a FROM t WHERE a = :a AND b = 1', ['a' => $value]);
        self::assertSame('SELECT a FROM t WHERE a = $1 AND b = 1', $sql);
        self::assertSame([$value], $this->db->getParams());
    }

    #[DataProvider('placeholders')]
    public function testPlaceholders(string $mysql, array $values, string $expected, array $params): void
    {
        self::assertSame($expected, trim(preg_replace('/\s+/', ' ', $this->db->translate($mysql, $values))));
        self::assertSame($params, $this->db->getParams());
    }

    public static function placeholders(): array
    {
        return [
            'same name twice'   => ['SELECT a FROM t WHERE a = :x OR b = :x', ['x' => 'y'], 'SELECT a FROM t WHERE a = $1 OR b = $2', ['y', 'y']],
            'not in strings'    => ["SELECT a FROM t WHERE a = '10:30' AND b = ':x'", [], "SELECT a FROM t WHERE a = '10:30' AND b = ':x'", []],
            'unused values'     => ['SELECT a FROM t', ['x' => 'y'], 'SELECT a FROM t', []],
            'zero date'         => ['SELECT a FROM t WHERE d > :d', ['d' => '0000-00-00 00:00:00'], 'SELECT a FROM t WHERE d > $1', ['-infinity']],
            'broken characters' => ['SELECT a FROM t WHERE a = :a', ['a' => "x\0y\xc3"], 'SELECT a FROM t WHERE a = $1', ['xy?']],
            'fulltext'          => ['SELECT a FROM t WHERE MATCH (t.a,t.b) AGAINST (:s IN BOOLEAN MODE)', ['s' => 'foo*'], 'SELECT a FROM t WHERE streber_match($1,t.a,t.b)', ['foo*']],
            'update converts'   => [
                'UPDATE task SET name = :name, prio = :prio, closed = :closed WHERE id=7', ['name' => '0000-00-00', 'prio' => '', 'closed' => NULL],
                'UPDATE task SET name = $1, prio = $2, closed = $3 WHERE id=7', ['0000-00-00', '0', '-infinity'],
            ],
            'insert generates id' => [
                'INSERT INTO item (id, name) VALUES(:id, :name)', ['id' => 0, 'name' => "it's"],
                'INSERT INTO "item" ("id", "name") VALUES (DEFAULT, $1) RETURNING id', ["it's"],
            ],
        ];
    }

    public function testMissingValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->db->translate('SELECT a FROM t WHERE a = :a', ['b' => 1]);
    }

    /**
     * Text belongs into a placeholder. Constants and numbers with intval() don't need quotes.
     */
    public function testQueriesContainNoQuotedVariables(): void
    {
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!str_ends_with($file->getPathname(), '.php') || str_contains(strtr($file->getPathname(), '\\', '/'), '/src/lib/')) {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/\b(SELECT|WHERE|AND|OR|SET|VALUES|AGAINST)\b[^"]*[=<>(,]\s*\'\s*(\{?\$|"\s*\.\s*+(?![A-Z]+_))/', $line)) {
                    $found[] = basename($file->getPathname()) . ':' . ($number + 1) . ' ' . trim($line);
                }
            }
        }
        self::assertSame([], $found);
    }

    public static function values(): array
    {
        return [["it's"], ["\\' OR 1=1 --"], ['\\'], ['C:\\new\\table'], ['"; DROP TABLE t; --'], ["a\nb\tc"], ['Ümläute €'], ["''"], ['`x`']];
    }
}
