<?php

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $filePath = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_file($filePath)) {
        return false;
    }
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Application;
use App\Core\Request;
use App\Core\Router;

$router = new Router();
$registerRoutes = require BASE_PATH . '/config/routes.php';
$registerRoutes($router);

$request = new Request();
$response = Application::handle($router, $request);
$response->send();
