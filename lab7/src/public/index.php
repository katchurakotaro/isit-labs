<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

date_default_timezone_set('Europe/Moscow');
ini_set('display_errors', '0');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
$isApi = $path === '/api' || str_starts_with($path, '/api/');
if (!$isApi) {
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
}

$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';
require BASE_PATH . '/routes/api.php';
try {
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (App\Core\RequestError $error) {
    if ($isApi) {
        jsonResponse(['error' => $error->getMessage()] + ($error->errors ? ['errors' => $error->errors] : []), $error->status);
    }
    if ($error->status === 404) notFound();
    http_response_code($error->status);
    view('errors/request', ['title' => $error->getMessage(), 'status' => $error->status]);
} catch (Throwable $error) {
    error_log((string) $error);
    if ($isApi) jsonResponse(['error' => 'Внутренняя ошибка сервера'], 500);
    http_response_code(500);
    view('errors/500', ['message' => config('debug') ? $error->getMessage() : null]);
}
