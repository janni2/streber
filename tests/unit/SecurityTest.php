<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if (!function_exists('startedIndexPhp')) {
    function startedIndexPhp() {}
}
require_once __DIR__ . '/../../src/std/security.inc.php';

final class SecurityTest extends TestCase
{
    public function testPasswordIsHashedWithSalt(): void
    {
        $hash = hashPassword('secret');
        self::assertNotSame($hash, hashPassword('secret'));
        self::assertTrue(verifyPassword('secret', $hash));
        self::assertFalse(verifyPassword('Secret', $hash));
        self::assertFalse(passwordNeedsRehash($hash));
    }

    public function testLegacyPasswordIsAcceptedOnce(): void
    {
        self::assertTrue(verifyPassword('secret', md5('secret')));
        self::assertFalse(verifyPassword('other', md5('secret')));
        self::assertTrue(passwordNeedsRehash(md5('secret')));
    }

    public function testStoredHashIsNoPassword(): void
    {
        self::assertFalse(verifyPassword(md5('secret'), md5('secret')));
        self::assertFalse(verifyPassword(hashPassword('secret'), hashPassword('secret')));
    }

    public function testEmptyPasswordNeverMatches(): void
    {
        self::assertFalse(verifyPassword('', ''));
        self::assertFalse(verifyPassword('', md5('')));
        self::assertFalse(verifyPassword('', hashPassword('')));
        self::assertFalse(verifyPassword(null, null));
        self::assertFalse(verifyPassword('secret', ''));
    }

    public function testSecretTokens(): void
    {
        self::assertTrue(isSecretToken(createSecretToken()));
        self::assertNotSame(createSecretToken(), createSecretToken());
        foreach (['', '-', '0', null, 'abc', str_repeat('g', 32), str_repeat('a', 33), str_repeat('a', 32) . "\n"] as $invalid) {
            self::assertFalse(isSecretToken($invalid));
        }
    }

    public function testAccessTokensExpire(): void
    {
        $token = createAccessToken(1_800_000_000);
        self::assertTrue(isValidAccessToken($token, 1_800_000_000 + ACCESS_TOKEN_LIFETIME));
        self::assertFalse(isValidAccessToken($token, 1_800_000_001 + ACCESS_TOKEN_LIFETIME));
        self::assertFalse(isValidAccessToken('', 0));
        self::assertFalse(isValidAccessToken(md5('former identifier'), 0));
    }

    public function testCsrfTokenBelongsToCookie(): void
    {
        $cookie = createSecretToken();
        self::assertTrue(isValidCsrfToken(getCsrfToken($cookie), $cookie));
        self::assertFalse(isValidCsrfToken(getCsrfToken($cookie), createSecretToken()));
        self::assertFalse(isValidCsrfToken('', $cookie));
        self::assertFalse(isValidCsrfToken(null, $cookie));
        self::assertFalse(isValidCsrfToken('', ''));
        self::assertStringNotContainsString($cookie, getCsrfToken($cookie));
    }

    #[DataProvider('origins')]
    public function testOrigin(bool $expected, array $server): void
    {
        self::assertSame($expected, isRequestFromSameSite($server + ['HTTP_HOST' => 'localhost:8080']));
    }

    public static function origins(): array
    {
        return [
            [true, []],
            [true, ['HTTP_ORIGIN' => 'http://localhost:8080']],
            [false, ['HTTP_ORIGIN' => 'http://localhost:9000']],
            [false, ['HTTP_ORIGIN' => 'https://evil.example']],
            [false, ['HTTP_ORIGIN' => 'null']],
            [true, ['HTTP_SEC_FETCH_SITE' => 'same-origin']],
            [false, ['HTTP_SEC_FETCH_SITE' => 'cross-site']],
            [false, ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_ORIGIN' => 'http://localhost:8080']],
        ];
    }

    public function testFilenamesHaveNoPath(): void
    {
        self::assertSame('_______settings_db_settings_php', asFilename('../../_settings/db_settings.php'));
        self::assertSame('', asFilename(null));
    }

    #[DataProvider('orders')]
    public function testOrderBy(string $order, string $expected): void
    {
        self::assertSame($expected, asOrderBy($order));
    }

    public static function orders(): array
    {
        return [
            ['name', 'name'],
            [' is_folder DESC,  parent_task, prio ASC', 'is_folder DESC, parent_task, prio ASC'],
            ['i.created desc', 'i.created desc'],
            ['1', ''],
            ['name -- ', ''],
            ['name; DROP TABLE x', ''],
            ['(SELECT password FROM person)', ''],
            ['name, 2, sleep', 'name, sleep'],
            ["name\n", 'name'],
        ];
    }
}
