<?php

namespace Poller\Tests\Web;

use PHPUnit\Framework\TestCase;

/**
 * Drives www/index.php over HTTP with PHP's built-in server, so the router's CSRF check, the
 * session cookie and the logout route are tested as a browser meets them. Sessions are kept in
 * a temporary directory, never the system one.
 */
class FrontControllerTest extends TestCase
{
    private static $server;
    private static string $base;
    private static string $savePath;

    public static function setUpBeforeClass(): void
    {
        self::$savePath = sys_get_temp_dir() . '/poller-front-test-' . bin2hex(random_bytes(4));
        mkdir(self::$savePath);

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $root = dirname(__DIR__, 2);
        self::$server = proc_open(
            [PHP_BINARY, '-d', 'session.save_path=' . self::$savePath, '-S', "127.0.0.1:$port", '-t', "$root/www", "$root/www/index.php"],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        self::$base = "http://127.0.0.1:$port";

        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port);
            if ($socket) {
                fclose($socket);
                return;
            }
            usleep(50000);
        }
        self::fail('the built-in server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        array_map('unlink', glob(self::$savePath . '/*') ?: []);
        rmdir(self::$savePath);
    }

    /**
     * @return array{status: int, headers: string[], body: string}
     */
    private function request(string $method, string $path, string $cookie = '', array $post = []): array
    {
        $headers = "Content-Type: application/x-www-form-urlencoded\r\n";
        if ($cookie !== '') {
            $headers .= "Cookie: $cookie\r\n";
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $headers,
            'content' => http_build_query($post),
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);
        $body = (string)file_get_contents(self::$base . $path, false, $context);
        $responseHeaders = $http_response_header;
        preg_match('{^HTTP/\S+ (\d+)}', $responseHeaders[0], $match);
        return ['status' => (int)$match[1], 'headers' => $responseHeaders, 'body' => $body];
    }

    private function header(array $response, string $name): ?string
    {
        foreach ($response['headers'] as $line) {
            if (stripos($line, "$name:") === 0) {
                return trim(substr($line, strlen($name) + 1));
            }
        }
        return null;
    }

    /** A signed-in session written straight to the session store. */
    private function signedInSession(string $token): string
    {
        $id = bin2hex(random_bytes(13));
        $data = 'userInfo|' . serialize((object)['name' => 'tester']) . 'csrf_token|' . serialize($token);
        file_put_contents(self::$savePath . "/sess_$id", $data);
        return $id;
    }

    public function testSessionCookieIsHttpOnlyAndLax(): void
    {
        $cookie = $this->header($this->request('GET', '/no-such-page'), 'Set-Cookie');

        $this->assertNotNull($cookie);
        $this->assertStringContainsString('HttpOnly', $cookie);
        $this->assertStringContainsString('SameSite=Lax', $cookie);
        $this->assertStringContainsString('path=/', $cookie);
    }

    public function testASessionIdTheServerDidNotIssueIsReplaced(): void
    {
        $cookie = $this->header($this->request('GET', '/no-such-page', 'PHPSESSID=chosenbysomeoneelse123'), 'Set-Cookie');

        $this->assertNotNull($cookie);
        $this->assertStringStartsWith('PHPSESSID=', $cookie);
        $this->assertStringNotContainsString('chosenbysomeoneelse123', $cookie);
    }

    public function testUnknownRouteIs404(): void
    {
        $this->assertSame(404, $this->request('GET', '/no-such-page')['status']);
    }

    public function testPostWithoutASessionCookieIsRefusedAndStartsNoSession(): void
    {
        $response = $this->request('POST', '/settings', '', ['sonarUrl' => 'example']);

        $this->assertSame(403, $response['status']);
        $this->assertNull($this->header($response, 'Set-Cookie'));
        $this->assertStringContainsString('did not come from this poller', $response['body']);
    }

    public function testEveryPostRouteRefusesAMissingOrWrongToken(): void
    {
        $token = bin2hex(random_bytes(32));
        $session = 'PHPSESSID=' . $this->signedInSession($token);

        foreach (['/', '/settings', '/credentials', '/delete_credential', '/logout'] as $path) {
            $this->assertSame(403, $this->request('POST', $path, $session)['status'], "POST $path without a token");
            $wrong = ['csrf_token' => bin2hex(random_bytes(32))];
            $this->assertSame(403, $this->request('POST', $path, $session, $wrong)['status'], "POST $path with a wrong token");
        }
        // Still signed in: none of the refused requests reached a controller.
        $this->assertSame(200, $this->request('GET', '/home', $session)['status']);
    }

    public function testLogoutIsNotAvailableOverGet(): void
    {
        $this->assertSame(404, $this->request('GET', '/logout')['status']);
    }

    public function testLogoutWithTheTokenEndsTheSession(): void
    {
        $token = bin2hex(random_bytes(32));
        $id = $this->signedInSession($token);

        $response = $this->request('POST', '/logout', "PHPSESSID=$id", ['csrf_token' => $token]);

        $this->assertSame(302, $response['status']);
        $this->assertSame('/', $this->header($response, 'Location'));
        $cookie = (string)$this->header($response, 'Set-Cookie');
        $this->assertStringStartsWith('PHPSESSID=deleted', $cookie);
        $this->assertStringContainsString('Max-Age=0', $cookie);
        $this->assertStringContainsString('HttpOnly', $cookie);
        $this->assertStringContainsString('SameSite=Lax', $cookie);
        $this->assertFileDoesNotExist(self::$savePath . "/sess_$id");
        // The old cookie no longer signs anyone in.
        $home = $this->request('GET', '/home', "PHPSESSID=$id");
        $this->assertSame(302, $home['status']);
        $this->assertSame('/', $this->header($home, 'Location'));
    }
}
