<?php

require(__DIR__ . '/../vendor/autoload.php');

use Poller\Web\Controllers\AuthedUserController;
use Poller\Web\Controllers\LoginController;
use Poller\Web\Loader;
use Poller\Web\Services\Session;

Session::start($_SERVER, $_COOKIE);

$dispatcher = FastRoute\simpleDispatcher(function(FastRoute\RouteCollector $r) {
    $r->addRoute('GET', '/', [LoginController::class, 'show']);
    $r->addRoute('POST', '/', [LoginController::class, 'auth']);
    $r->addRoute('GET', '/home', [AuthedUserController::class, 'handle']);
    $r->addRoute(['GET', 'POST'], '/settings', [AuthedUserController::class, 'handle']);
    $r->addRoute('POST', '/logout', [AuthedUserController::class, 'handle']);
    $r->addRoute(['GET', 'POST'], '/credentials', [AuthedUserController::class, 'handle']);
    $r->addRoute(['GET', 'POST'], '/delete_credential', [AuthedUserController::class, 'handle']);
});

$httpMethod = $_SERVER['REQUEST_METHOD'];
$uri = $_SERVER['REQUEST_URI'];

if (false !== $pos = strpos($uri, '?')) {
    $uri = substr($uri, 0, $pos);
}
$uri = rawurldecode($uri);

// Every POST changes state (sign in, settings, credentials, sign out), so every POST must
// carry this session's CSRF token. A form posted from another site never has it.
if (!Session::requestAllowed($httpMethod, $_POST, $_SESSION ?? [])) {
    http_response_code(403);
    $loader = new Loader();
    $loader->load('error.html')->display([
        'code' => 403,
        'message' => 'This form has expired or did not come from this poller. Go back, reload the page and try again.',
    ]);
    exit();
}

$routeInfo = $dispatcher->dispatch($httpMethod, $uri);
switch ($routeInfo[0]) {
    case FastRoute\Dispatcher::FOUND:
        $handler = $routeInfo[1];
        $vars = $routeInfo[2];
        $controller = new $handler[0];
        $method = $handler[1];
        return $controller->$method($uri, $httpMethod, $vars);
    case FastRoute\Dispatcher::NOT_FOUND:
    default:
        http_response_code(404);
        $loader = new Loader();
        $template = $loader->load('404.html');
        $template->display();
        break;
}
