<?php if(!function_exists('startedIndexPhp')) { header("location:../index.php"); exit();}
# streber - a php based project management system
# Distributed under the terms and conditions of the GPL as stated in docs/license.txt

/**
 * passwords, random tokens and protection against forged requests
 *
 * These functions neither need the database nor the current user, see tests/unit/SecurityTest.php
 */

/** seconds until links sent by mail (activation, password reminder) become invalid */
define('ACCESS_TOKEN_LIFETIME', 7 * 24 * 60 * 60);


function hashPassword(?string $password): string
{
    return password_hash((string)$password, PASSWORD_DEFAULT);
}


/**
* before password_hash() has been introduced, passwords were stored as md5
*/
function isLegacyPasswordHash(?string $hash): bool
{
    return preg_match('/^[0-9a-f]{32}$/D', (string)$hash) === 1;
}


/**
* people without password can't login
*
* @phpstan-impure       it also takes time on purpose
*/
function verifyPassword(?string $password, ?string $hash): bool
{
    $password= (string)$password;
    $hash= (string)$hash;

    if($password === '' || $hash === '') {
        ### take as long as for existing accounts, to not reveal which ones exist ###
        $ignored= password_verify('-', '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZabcde');
        return false;
    }
    if(isLegacyPasswordHash($hash)) {
        return hash_equals($hash, md5($password));
    }
    return password_verify($password, $hash);
}


function passwordNeedsRehash(?string $hash): bool
{
    return isLegacyPasswordHash($hash) || password_needs_rehash((string)$hash, PASSWORD_DEFAULT);
}


/**
* 128 bit as 32 hex digits
*/
function createSecretToken(): string
{
    return bin2hex(random_bytes(16));
}


function isSecretToken(mixed $token): bool
{
    return is_string($token) && preg_match('/^[0-9a-f]{32}$/D', $token) === 1;
}


/**
* token for links inside of mails, which allow to login without password.
* The last 8 digits hold the time when it expires.
*/
function createAccessToken(?int $now= NULL): string
{
    return createSecretToken() . sprintf('%08x', ($now ?? time()) + ACCESS_TOKEN_LIFETIME);
}


function isValidAccessToken(mixed $token, ?int $now= NULL): bool
{
    return is_string($token)
        && preg_match('/^[0-9a-f]{40}$/D', $token) === 1
        && hexdec(substr($token, 32)) >= ($now ?? time());
}


/**
* The token is derived from the secret inside of the login cookie: other sites can not read it, and it
* changes whenever the cookie does.
*/
function getCsrfToken(mixed $cookie_string): string
{
    if(!isSecretToken($cookie_string)) {
        return '';
    }
    return hash_hmac('sha256', 'streber csrf token', $cookie_string);
}


function isValidCsrfToken(mixed $token, mixed $cookie_string): bool
{
    $expected= getCsrfToken($cookie_string);
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}


/**
* false if the browser tells that the request has been sent by a page of another site. This also protects
* forms which are used before logging in.
*/
function isRequestFromSameSite(array $server): bool
{
    if(isset($server['HTTP_SEC_FETCH_SITE'])) {
        return in_array($server['HTTP_SEC_FETCH_SITE'], array('same-origin', 'none'), true);
    }
    if(isset($server['HTTP_ORIGIN'])) {
        $origin= parse_url($server['HTTP_ORIGIN']);
        if(!isset($origin['host'])) {
            return false;
        }
        $host= $origin['host'] . (isset($origin['port']) ? ':' . $origin['port'] : '');
        return strcasecmp($host, $server['HTTP_HOST'] ?? '') === 0;
    }
    return true;
}


function isHttpsRequest(array $server): bool
{
    return !empty($server['HTTPS']) && strtolower($server['HTTPS']) !== 'off';
}


function getCookieOptions(int $lifetime): array
{
    return array(
        'expires'   => time() + $lifetime,
        'path'      => '',
        'secure'    => isHttpsRequest($_SERVER) || confGet('SELF_PROTOCOL') == 'https',
        'httponly'  => true,
        'samesite'  => 'Lax',
    );
}


/**
* keeps how the current user wants to see a list, e.g. its order or filter
*/
function storeViewSetting(string $name, mixed $value): void
{
    setcookie($name, (string)$value, getCookieOptions(30*24*60*60));
}


function sendSecurityHeaders(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    if($policy= confGet('CONTENT_SECURITY_POLICY')) {
        header('Content-Security-Policy: ' . $policy);
    }
}


/**
* names of uploaded files are used to build paths
*/
function asFilename(?string $name): string
{
    return preg_replace("/[^a-z0-9-_]/i", '_', (string)$name);
}


/**
* only allows columns with an optional direction, e.g. "i.modified DESC, name"
*/
function asOrderBy(?string $str): string
{
    $parts= array();
    foreach(explode(',', (string)$str) as $part) {
        $part= trim($part);
        if(preg_match('/^[a-z_]\w*(\.[a-z_]\w*)?(\s+(asc|desc))?$/iD', $part)) {
            $parts[]= $part;
        }
    }
    return implode(', ', $parts);
}
?>
