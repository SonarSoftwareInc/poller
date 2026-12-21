<?php

namespace Poller\Tests\Web;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Poller\Web\Services\Session;

/**
 * Session::start(), signIn() and destroy() against a real PHP session. Each test runs in its own
 * process, because a session and its ini settings cannot be undone within one.
 */
class SessionLifecycleTest extends TestCase
{
    private string $savePath;

    protected function setUp(): void
    {
        $this->savePath = sys_get_temp_dir() . '/poller-session-test-' . bin2hex(random_bytes(4));
        mkdir($this->savePath);
        ini_set('session.save_path', $this->savePath);
        ini_set('session.use_strict_mode', '0');
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        array_map('unlink', glob($this->savePath . '/*') ?: []);
        rmdir($this->savePath);
    }

    private function sessionFile(string $id): string
    {
        return $this->savePath . '/sess_' . $id;
    }

    #[RunInSeparateProcess]
    public function testStartHardensTheSessionOverHttp(): void
    {
        Session::start(['REQUEST_METHOD' => 'GET', 'SERVER_PORT' => '80'], []);

        $this->assertSame(PHP_SESSION_ACTIVE, session_status());
        $this->assertSame('1', ini_get('session.use_strict_mode'));
        $this->assertSame('1', ini_get('session.use_only_cookies'));
        $this->assertSame('0', ini_get('session.use_trans_sid'));
        $params = session_get_cookie_params();
        $this->assertTrue($params['httponly']);
        $this->assertSame('Lax', $params['samesite']);
        $this->assertSame('/', $params['path']);
        $this->assertSame(0, $params['lifetime']);
        $this->assertFalse($params['secure']);
    }

    #[RunInSeparateProcess]
    public function testStartSetsSecureOverHttps(): void
    {
        Session::start(['REQUEST_METHOD' => 'GET', 'HTTPS' => 'on', 'SERVER_PORT' => '443'], []);

        $this->assertTrue(session_get_cookie_params()['secure']);
    }

    #[RunInSeparateProcess]
    public function testStartStartsNoSessionForACookielessPost(): void
    {
        Session::start(['REQUEST_METHOD' => 'POST'], []);

        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertSame([], glob($this->savePath . '/sess_*'));
    }

    #[RunInSeparateProcess]
    public function testSignInIssuesANewSessionIdAndToken(): void
    {
        Session::start(['REQUEST_METHOD' => 'GET'], []);
        $_SESSION['before'] = 'kept';
        $oldId = session_id();
        $oldToken = Session::csrfToken();
        session_write_close();
        session_start();
        $this->assertFileExists($this->sessionFile($oldId));

        $user = (object)['name' => 'tester'];
        Session::signIn($user);

        $this->assertNotSame($oldId, session_id());
        $this->assertFileDoesNotExist($this->sessionFile($oldId));
        $this->assertSame($user, $_SESSION['userInfo']);
        $this->assertSame('kept', $_SESSION['before']);
        $newToken = Session::csrfToken();
        $this->assertNotSame('', $newToken);
        $this->assertNotSame($oldToken, $newToken);
        $this->assertFalse(Session::requestAllowed('POST', ['csrf_token' => $oldToken], $_SESSION));
        $this->assertTrue(Session::requestAllowed('POST', ['csrf_token' => $newToken], $_SESSION));
    }

    #[RunInSeparateProcess]
    public function testDestroyClearsTheSessionAndRemovesItsFile(): void
    {
        Session::start(['REQUEST_METHOD' => 'GET'], []);
        $_SESSION['userInfo'] = (object)['name' => 'tester'];
        Session::csrfToken();
        $id = session_id();
        session_write_close();
        session_start();
        $this->assertFileExists($this->sessionFile($id));

        Session::destroy();

        $this->assertSame([], $_SESSION);
        $this->assertSame(PHP_SESSION_NONE, session_status());
        $this->assertFileDoesNotExist($this->sessionFile($id));
    }
}
