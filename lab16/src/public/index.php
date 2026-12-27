<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\{Auth, Events, RequestError, Router};

ini_set('display_errors', '0');
$GLOBALS['request_started']=microtime(true);
header_register_callback([App\Core\ResponseMetrics::class,'headers']);
$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';
if ($path === '/') {
    header('Location: /client/');
    exit;
}
header('X-Request-Id: ' . Events::requestId());
$router = new Router();
require BASE_PATH . '/routes/api.php';
function recordServerError(Throwable $error, int $status, string $method, string $path): void
{
    Events::log('server_error','Ошибка сервера', ['details'=>[
        'class'=>get_class($error),'file'=>basename($error->getFile()),'line'=>$error->getLine(),
        'method'=>$method,'path'=>$path,'code'=>$status
    ]]);
}
try {
    if ($path === '/api' || str_starts_with($path, '/api/')) {
        header('Cache-Control: no-store');
        if ($path !== '/api/auth/login' || $method !== 'POST') $GLOBALS['actor'] = Auth::requireUser();
    }
    $router->dispatch($method, $path);
} catch (RequestError $error) {
    if (in_array($error->status,[500,503],true)) recordServerError($error,$error->status,$method,$path);
    if ($error->status === 401) header('WWW-Authenticate: Bearer');
    jsonResponse(['error' => $error->getMessage()] + ($error->errors ? ['errors' => $error->errors] : []), $error->status);
} catch (PDOException $error) {
    $state = (string) $error->getCode();
    if (in_array($state, ['23505','23503','23001'], true)) jsonResponse(['error' => 'Конфликт связанных данных или уникальности'], 409);
    $status = (str_starts_with($state, '08') || $state === '57P01') ? 503 : 500;
    recordServerError($error,$status,$method,$path);
    if ($status === 503) jsonResponse(['error' => 'База данных недоступна'], 503);
    error_log($error->getMessage());
    jsonResponse(['error' => 'Внутренняя ошибка сервера'], 500);
} catch (Throwable $error) {
    recordServerError($error,$error->getCode() === 503 ? 503 : 500,$method,$path);
    if ($error->getCode() === 503) jsonResponse(['error' => 'База данных недоступна'], 503);
    error_log($error->getMessage());
    jsonResponse(['error' => 'Внутренняя ошибка сервера'], 500);
}
