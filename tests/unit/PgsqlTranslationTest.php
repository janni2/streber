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
    public function testSecuredValuesStayInsideOfTheirString(string $value): void
    {
        $sql = $this->db->translate("SELECT a FROM t WHERE a = '" . $this->db->secure($value) . "'");
        self::assertSame("SELECT a FROM t WHERE a = '" . str_replace("'", "''", $value) . "'", $sql);
    }

    public static function values(): array
    {
        return [["it's"], ["\\' OR 1=1 --"], ['\\'], ['C:\\new\\table'], ['"; DROP TABLE t; --'], ["a\nb\tc"], ['Ümläute €'], ["''"], ['`x`']];
    }
}
