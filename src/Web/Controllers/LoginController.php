<?php

namespace Poller\Web\Controllers;

use InvalidArgumentException;
use Poller\Services\SonarInstance;
use Poller\Web\Loader;
use Poller\Web\Services\Auth;
use Poller\Web\Services\Database;
use Throwable;

class LoginController
{
    public function show()
    {
        $database = new Database();
        $url = $database->get(Database::SONAR_URL);
        // Only offer a stored name the form would accept (see auth()).
        if ($url !== null && !SonarInstance::isValidName($url)) {
            $url = null;
        }
        $loader = new Loader();
        $template = $loader->load('login.html');
        $template->display([
            'url' => $url
        ]);
    }

    public function auth()
    {
        $loader = new Loader();
        $template = $loader->load('login.html');
        $auth = new Auth();

        $instanceName = (string)($_POST['sonarUrl'] ?? '');
        $database = new Database();
        $configuredName = $database->get(Database::SONAR_URL);
        // A stored value that is not a valid instance name (saved by an older version) cannot be
        // signed in to, so it must not lock the poller: treat it as not configured, which lets an
        // administrator sign in and correct it on the Settings tab.
        if ($configuredName !== null && !SonarInstance::isValidName($configuredName)) {
            $configuredName = null;
        }

        try {
            $url = SonarInstance::url($instanceName);
        } catch (InvalidArgumentException $e) {
            echo $template->render([
                'error' => $e->getMessage(),
                'url' => $configuredName,
            ]);
            die();
        }

        // Once the poller is configured, only users of that instance may sign in. Without this,
        // an account on any other instance would be enough to access this poller.
        if ($configuredName !== null && !SonarInstance::namesMatch($configuredName, $instanceName)) {
            echo $template->render([
                'error' => 'This poller is configured for a different Sonar instance.',
                'url' => $configuredName,
            ]);
            die();
        }

        $username = (string)($_POST['inputUsername'] ?? '');
        $password = (string)($_POST['inputPassword'] ?? '');

        try {
            $userInfo = $auth->validateCredentials($url, $username, $password);
            session_regenerate_id(true);
            $_SESSION['userInfo'] = $userInfo;
            header("Location: /home");
            exit();
        } catch (Throwable $e) {
            echo $template->render([
                'error' => $e->getMessage(),
                'url' => $configuredName,
            ]);
            die();
        }
    }
}
