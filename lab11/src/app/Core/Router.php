<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];
    private array $names = [];
    private const PARAMETER = '/\{([A-Za-z][A-Za-z0-9_]*)\}/';

    public function get(string $path, array $handler, string $name): void
    {
        $this->add('GET', $path, $handler, $name);
    }

    public function post(string $path, array $handler, string $name): void
    {
        $this->add('POST', $path, $handler, $name);
    }

    public function add(string $method, string $path, array $handler, string $name): void
    {
        $parts = preg_split(self::PARAMETER, $path, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pattern = '';
        foreach ($parts as $index => $part) {
            $pattern .= $index % 2 ? '(?P<' . $part . '>[^/]+)' : preg_quote($part, '~');
        }
        $this->routes[] = [$method, '~\A' . $pattern . '\z~', $handler];
        $this->names[$name] = $path;
    }

    public function url(string $name, array $parameters = []): string
    {
        $path = $this->names[$name] ?? throw new \LogicException('Unknown route name');
        return preg_replace_callback(self::PARAMETER, static function (array $match) use ($parameters): string {
            return rawurlencode((string) ($parameters[$match[1]] ?? throw new \LogicException('Missing route parameter')));
        }, $path);
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = rtrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/') ?: '/';
        $allowed = [];
        foreach ($this->routes as [$verb, $pattern, $handler]) {
            if (!preg_match($pattern, $path, $params)) continue;
            if ($verb !== $method) {
                $allowed[] = $verb;
                continue;
            }
            [$class, $action] = $handler;
            $args = array_filter($params, 'is_string', ARRAY_FILTER_USE_KEY);
            (new $class())->$action(...$args);
            return;
        }
        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            throw new RequestError(405, 'Метод запроса недоступен для этого адреса');
        }
        throw new RequestError(404, 'Маршрут не найден');
    }
}
