<?php

// FrontControllerTest's built-in server runs this instead of www/index.php: it puts the Auth
// stand-in in place before the autoloader, then hands the request to the real front controller.

require __DIR__ . '/auth-stub.php';

return require __DIR__ . '/../../../www/index.php';
