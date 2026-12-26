<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/std/login_limit.inc.php';

final class LoginLimitTest extends TestCase
{
    private string $dir;
    private LoginLimit $limit;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/streber' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->limit = new LoginLimit($this->dir, 900, 3, 5);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    private function fail3(string $name, string $address, int $now): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->limit->addFailure($name, $address, $now);
        }
    }

    public function testBlocksNicknameFromSameAddressOnly(): void
    {
        $now = time();
        $this->limit->addFailure('pat', '1.1.1.1', $now);
        $this->limit->addFailure('pat', '1.1.1.1', $now);
        self::assertFalse($this->limit->isBlocked('pat', '1.1.1.1', $now));
        $this->limit->addFailure('Pat ', '1.1.1.1', $now);
        self::assertTrue($this->limit->isBlocked('pat', '1.1.1.1', $now));
        self::assertFalse($this->limit->isBlocked('pat', '2.2.2.2', $now));
        self::assertFalse($this->limit->isBlocked('admin', '1.1.1.1', $now));
    }

    public function testBlocksAddressForAllNicknames(): void
    {
        $now = time();
        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            $this->limit->addFailure($name, '1.1.1.1', $now);
        }
        self::assertTrue($this->limit->isBlocked('admin', '1.1.1.1', $now));
    }

    public function testExpires(): void
    {
        $now = time();
        $this->fail3('pat', '1.1.1.1', $now);
        self::assertTrue($this->limit->isBlocked('pat', '1.1.1.1', $now + 899));
        self::assertFalse($this->limit->isBlocked('pat', '1.1.1.1', $now + 900));
        $this->limit->addFailure('other', '2.2.2.2', $now + 1000);
        self::assertCount(2, glob($this->dir . '/*'));
    }

    public function testLoginResetsNicknameButNotAddress(): void
    {
        $now = time();
        $this->fail3('pat', '1.1.1.1', $now);
        $this->limit->clear('pat', '1.1.1.1');
        self::assertFalse($this->limit->isBlocked('pat', '1.1.1.1', $now));
        $this->limit->addFailure('x', '1.1.1.1', $now);
        $this->limit->addFailure('y', '1.1.1.1', $now);
        self::assertTrue($this->limit->isBlocked('pat', '1.1.1.1', $now));
    }

    public function testZeroDisables(): void
    {
        $limit = new LoginLimit($this->dir, 900, 0, 0);
        $this->fail3('pat', '1.1.1.1', time());
        self::assertFalse($limit->isBlocked('pat', '1.1.1.1'));
    }
}
