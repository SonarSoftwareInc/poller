<?php

namespace Poller\Tests\Web;

use PHPUnit\Framework\TestCase;

/**
 * Drives www/index.php over HTTP with PHP's built-in server, so the router's CSRF check, the
 * session cookie, sign-in and the logout route are tested as a browser meets them. Sessions, the
 * settings database and the log are kept in a temporary directory, never the poller's own, and
 * sign-in uses Fixtures/auth-stub.php (loaded by Fixtures/router.php) instead of calling Sonar.
 */
class FrontControllerTest extends TestCase
{
    private static $server;
    private static string $base;
    private static string $dir;
    private static string $savePath;
    private static string $database;

    public static function setUpBeforeClass(): void
    {
        self::$dir = sys_get_temp_dir() . '/poller-front-test-' . bin2hex(random_bytes(4));
        self::$savePath = self::$dir . '/sessions';
        self::$database = self::$dir . '/database';
        mkdir(self::$savePath, 0700, true);

        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $root = dirname(__DIR__, 2);
        self::$server = proc_open(
            [
                PHP_BINARY,
                '-d', 'session.save_path=' . self::$savePath,
                '-S', "127.0.0.1:$port", '-t', "$root/www", __DIR__ . '/Fixtures/router.php',
            ],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', self::$dir . '/server.log', 'w']],
            $pipes,
            null,
            array_merge(getenv(), [
                'SONAR_POLLER_DATABASE_PATH' => self::$database,
                'SONAR_POLLER_LOG_PATH' => self::$dir . '/poller.log',
            ])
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
        array_map('unlink', glob(self::$dir . '/*') ?: []);
        rmdir(self::$dir);
    }

    /** Rows of the server's settings database. */
    private function query(string $sql): array
    {
        return (new \PDO('sqlite:' . self::$database))->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function cookieId(array $response): ?string
    {
        $cookie = $this->header($response, 'Set-Cookie');
        return $cookie !== null && preg_match('/^PHPSESSID=([^;]+)/', $cookie, $m) ? $m[1] : null;
    }

    private function pageToken(array $response): string
    {
        preg_match('/name="csrf_token" value="([0-9a-f]*)"/', $response['body'], $m);
        return $m[1] ?? '';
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

    public function testSignInIssuesANewSessionAndToken(): void
    {
        $page = $this->request('GET', '/');
        $before = $this->cookieId($page);
        $tokenBefore = $this->pageToken($page);
        $this->assertNotNull($before);
        $this->assertSame(64, strlen($tokenBefore));

        $response = $this->request('POST', '/', "PHPSESSID=$before", [
            'csrf_token' => $tokenBefore,
            'sonarUrl' => 'example',
            'inputUsername' => 'tester',
            'inputPassword' => 'right-password',
        ]);

        $this->assertSame(302, $response['status'], strip_tags($response['body']));
        $this->assertSame('/home', $this->header($response, 'Location'));
        $after = $this->cookieId($response);
        $this->assertNotNull($after, 'sign-in must send a new session cookie');
        $this->assertNotSame($before, $after);
        $this->assertFileDoesNotExist(self::$savePath . "/sess_$before");

        $home = $this->request('GET', '/home', "PHPSESSID=$after");
        $this->assertSame(200, $home['status']);
        $tokenAfter = $this->pageToken($home);
        $this->assertSame(64, strlen($tokenAfter));
        $this->assertNotSame($tokenBefore, $tokenAfter);
        // The token from before sign-in no longer works.
        $this->assertSame(403, $this->request('POST', '/settings', "PHPSESSID=$after", ['csrf_token' => $tokenBefore])['status']);
        // The old session ID signs nobody in.
        $this->assertSame(302, $this->request('GET', '/home', "PHPSESSID=$before")['status']);
    }

    public function testRejectedSignInKeepsTheSession(): void
    {
        $page = $this->request('GET', '/');
        $id = $this->cookieId($page);

        $response = $this->request('POST', '/', "PHPSESSID=$id", [
            'csrf_token' => $this->pageToken($page),
            'sonarUrl' => 'example',
            'inputUsername' => 'tester',
            'inputPassword' => 'wrong-password',
        ]);

        $this->assertSame(200, $response['status']);
        $this->assertStringContainsString('Sonar rejected the sign in', $response['body']);
        $this->assertSame(302, $this->request('GET', '/home', "PHPSESSID=$id")['status']);
    }

    public function testSettingsSaveWithTheToken(): void
    {
        $token = bin2hex(random_bytes(32));
        $session = 'PHPSESSID=' . $this->signedInSession($token);

        $response = $this->request('POST', '/settings', $session, [
            'csrf_token' => $token,
            'sonarUrl' => 'example',
            'apiKey' => 'test-api-key',
            'logExceptions' => '1',
        ]);

        $this->assertSame(200, $response['status']);
        $settings = array_column($this->query('SELECT key, value FROM settings'), 'value', 'key');
        $this->assertSame('example', $settings['SONAR_URL'] ?? null);
        $this->assertSame('test-api-key', $settings['POLLER_API_KEY'] ?? null);
    }

    public function testCredentialsAddAndDeleteWithTheToken(): void
    {
        $token = bin2hex(random_bytes(32));
        $session = 'PHPSESSID=' . $this->signedInSession($token);

        $added = $this->request('POST', '/credentials', $session, [
            'csrf_token' => $token,
            'credentialType' => 'NETONIX_SSH',
            'username' => 'admin',
            'password' => 'device-password',
            'repeatPassword' => 'device-password',
            'port' => '22',
        ]);
        $this->assertSame(200, $added['status']);
        $this->assertSame(['NETONIX_SSH'], array_column($this->query('SELECT type FROM credentials'), 'type'));

        $deleted = $this->request('POST', '/delete_credential', $session, [
            'csrf_token' => $token,
            'type' => 'NETONIX_SSH',
        ]);
        $this->assertSame(200, $deleted['status']);
        $this->assertSame([], $this->query('SELECT type FROM credentials'));
    }
}
