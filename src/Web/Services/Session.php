<?php

namespace Poller\Web\Services;

/**
 * The web UI's session: hardened cookie settings, sign-out, and the CSRF token that every
 * POST must carry.
 */
class Session
{
    public const CSRF_FIELD = 'csrf_token';
    private const CSRF_KEY = 'csrf_token';

    /**
     * Start the session for a web request. Must run before any output.
     *
     * A POST that arrives without a session cookie cannot be legitimate (the form it came from
     * was served with one), and is typically a cross-site form, whose cookie the browser
     * withholds under SameSite=Lax. No session is started for it: starting one would send a new
     * cookie that replaces the user's, signing them out. The CSRF check then rejects the request.
     */
    public static function start(array $server, array $cookies): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (!self::shouldStart((string)($server['REQUEST_METHOD'] ?? 'GET'), $cookies)) {
            return;
        }
        // Reject session IDs the server did not issue, and never accept one from the URL.
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_set_cookie_params(self::cookieParams(self::isHttps($server)));
        session_start();
    }

    /**
     * Whether to start a session for this request: always, except for a POST that carries no
     * session cookie.
     */
    public static function shouldStart(string $method, array $cookies): bool
    {
        $name = session_name() ?: 'PHPSESSID';
        return strtoupper($method) !== 'POST'
            || (isset($cookies[$name]) && is_string($cookies[$name]) && $cookies[$name] !== '');
    }

    /**
     * Cookie settings for the session. Secure is only set over HTTPS, because the development
     * rig also serves plain HTTP and a Secure cookie would never be sent back there. SameSite is
     * Lax, not Strict: Strict drops the cookie when the poller is opened from a link on another
     * site, which starts a new session and signs the user out. Lax still withholds the cookie
     * from cross-site POSTs, and the CSRF token covers those regardless.
     */
    public static function cookieParams(bool $https): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    /**
     * Whether this request reached PHP over HTTPS. Forwarded headers are deliberately ignored:
     * the poller is served by its own nginx, never behind a proxy that sets them.
     */
    public static function isHttps(array $server): bool
    {
        $https = $server['HTTPS'] ?? '';
        return ($https !== '' && strtolower((string)$https) !== 'off')
            || (string)($server['SERVER_PORT'] ?? '') === '443';
    }

    /**
     * The CSRF token for this session, created on first use. Empty when no session is active
     * (command-line use of the templates).
     */
    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        if (!isset($_SESSION[self::CSRF_KEY]) || !is_string($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CSRF_KEY];
    }

    /**
     * Whether a submitted token matches the one stored in the session.
     *
     * @param mixed $expected the value stored in the session
     * @param mixed $given the value submitted with the form
     */
    public static function tokenMatches($expected, $given): bool
    {
        return is_string($expected)
            && $expected !== ''
            && is_string($given)
            && hash_equals($expected, $given);
    }

    /**
     * Whether a request may proceed: anything but POST always may; a POST must carry this
     * session's CSRF token.
     */
    public static function requestAllowed(string $method, array $post, array $session): bool
    {
        if (strtoupper($method) !== 'POST') {
            return true;
        }
        return self::tokenMatches($session[self::CSRF_KEY] ?? null, $post[self::CSRF_FIELD] ?? null);
    }

    /**
     * After a successful sign-in: a new session ID (no fixation) and a new CSRF token, so a
     * token seen before sign-in is worthless afterwards.
     */
    public static function signIn(object $userInfo): void
    {
        session_regenerate_id(true);
        unset($_SESSION[self::CSRF_KEY]);
        $_SESSION['userInfo'] = $userInfo;
    }

    /**
     * Sign out: clear the session data, expire the cookie and remove the session file.
     */
    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
        session_destroy();
    }
}
