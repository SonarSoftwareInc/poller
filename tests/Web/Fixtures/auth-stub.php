<?php

// Loaded by Fixtures/router.php before the autoloader, so this class is used instead of the real
// Auth and FrontControllerTest's sign-in never calls a Sonar instance.

namespace Poller\Web\Services;

use Poller\Web\Exceptions\AuthException;

class Auth
{
    public const USERNAME = 'tester';
    public const PASSWORD = 'right-password';

    public function validateCredentials(string $url, string $username, string $password): object
    {
        if ($username !== self::USERNAME || $password !== self::PASSWORD) {
            throw new AuthException('Sonar rejected the sign in (HTTP 401).');
        }
        return (object)['name' => $username, 'url' => $url];
    }
}
