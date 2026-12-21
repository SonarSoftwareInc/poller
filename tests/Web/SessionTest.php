<?php

namespace Poller\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Poller\Web\Services\Session;

class SessionTest extends TestCase
{
    public function testCookieIsHttpOnlyLaxAndSecureOnlyOverHttps(): void
    {
        $https = Session::cookieParams(true);
        $this->assertTrue($https['secure']);
        $this->assertTrue($https['httponly']);
        $this->assertSame('Lax', $https['samesite']);
        $this->assertSame('/', $https['path']);
        $this->assertSame(0, $https['lifetime']);

        $this->assertFalse(Session::cookieParams(false)['secure']);
    }

    public static function httpsServers(): array
    {
        return [
            'HTTPS on' => [['HTTPS' => 'on'], true],
            'HTTPS 1' => [['HTTPS' => '1'], true],
            'port 443' => [['SERVER_PORT' => '443'], true],
            'HTTPS off' => [['HTTPS' => 'off', 'SERVER_PORT' => '80'], false],
            'plain HTTP' => [['SERVER_PORT' => '80'], false],
            'nothing set' => [[], false],
            // The poller is never behind a proxy, so a client-supplied header must not count.
            'forwarded header only' => [['HTTP_X_FORWARDED_PROTO' => 'https', 'SERVER_PORT' => '80'], false],
        ];
    }

    #[DataProvider('httpsServers')]
    public function testIsHttps(array $server, bool $expected): void
    {
        $this->assertSame($expected, Session::isHttps($server));
    }

    public function testGetRequestsNeedNoToken(): void
    {
        $this->assertTrue(Session::requestAllowed('GET', [], []));
    }

    public static function posts(): array
    {
        $token = str_repeat('ab', 32);
        return [
            'matching token' => [[Session::CSRF_FIELD => $token], ['csrf_token' => $token], true],
            'lowercase method' => [[Session::CSRF_FIELD => $token], ['csrf_token' => $token], true, 'post'],
            'no token posted' => [[], ['csrf_token' => $token], false],
            'wrong token' => [[Session::CSRF_FIELD => str_repeat('cd', 32)], ['csrf_token' => $token], false],
            'empty token posted' => [[Session::CSRF_FIELD => ''], ['csrf_token' => $token], false],
            'array posted' => [[Session::CSRF_FIELD => [$token]], ['csrf_token' => $token], false],
            // A session that never rendered a form has no token; an empty post must not match it.
            'no token in session' => [[Session::CSRF_FIELD => ''], [], false],
            'empty token in session' => [[Session::CSRF_FIELD => ''], ['csrf_token' => ''], false],
        ];
    }

    #[DataProvider('posts')]
    public function testPostRequiresTheSessionToken(array $post, array $session, bool $expected, string $method = 'POST'): void
    {
        $this->assertSame($expected, Session::requestAllowed($method, $post, $session));
    }

    public function testNoSessionIsStartedForAPostWithoutASessionCookie(): void
    {
        // A cross-site form arrives without the cookie; starting a session would replace the user's.
        $this->assertFalse(Session::shouldStart('POST', []));
        $this->assertFalse(Session::shouldStart('POST', ['PHPSESSID' => '']));
        $this->assertFalse(Session::shouldStart('POST', ['other' => 'x']));
        $this->assertTrue(Session::shouldStart('POST', ['PHPSESSID' => 'abc']));
        $this->assertTrue(Session::shouldStart('GET', []));
    }

    public function testNoTokenWithoutAnActiveSession(): void
    {
        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame('', Session::csrfToken());
    }
}
