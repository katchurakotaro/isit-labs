<?php
declare(strict_types=1);

function config(string $key): mixed
{
    static $values;
    $values ??= require BASE_PATH . '/config/app.php';
    return $values[$key] ?? null;
}

function jsonResponse(mixed $data, int $status = 200): never
{
    http_response_code($status);
    if ($status !== 204) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
    exit;
}

function route(string $name, array $params = []): string
{
    global $router;
    return $router->url($name, $params);
}

function actor(): array
{
    return $GLOBALS['actor'] ?? throw new App\Core\RequestError(401, 'Требуется вход');
}

function requireRole(string $role): void
{
    if (actor()['role'] !== $role) throw new App\Core\RequestError(403, 'Недостаточно прав');
}
