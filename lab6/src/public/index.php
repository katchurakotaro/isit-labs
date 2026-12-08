<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

date_default_timezone_set('Europe/Moscow');
ini_set('display_errors', '0');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';
try {
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (App\Core\RequestError $error) {
    http_response_code($error->status);
    view('errors/request', ['title' => $error->getMessage(), 'status' => $error->status]);
} catch (Throwable $error) {
    error_log((string) $error);
    http_response_code(500);
    view('errors/500', ['message' => config('debug') ? $error->getMessage() : null]);
}
