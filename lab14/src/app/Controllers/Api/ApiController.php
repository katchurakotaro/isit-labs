<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RequestError;

abstract class ApiController
{
    protected function id(string $value): int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            ?: throw new RequestError(404, 'Запись не найдена');
    }

    protected function text(mixed $value, int $min, int $max): bool
    {
        if (!is_string($value)) return false;
        $length = preg_match_all('/./us', trim($value));
        return $length !== false && $length >= $min && $length <= $max;
    }

    protected function fields(array $body, array $rules, bool $partial = false): array
    {
        $errors = array_fill_keys(array_diff(array_keys($body), array_keys($rules)), 'Неизвестное поле');
        $clean = [];
        foreach ($rules as $field => [$valid, $message]) {
            if ($partial && !array_key_exists($field, $body)) continue;
            $value = $body[$field] ?? null;
            if (!$valid($value)) {
                $errors[$field] = $message;
            } else {
                $clean[$field] = is_string($value) ? trim($value) : $value;
            }
        }
        if (!$body && $partial) $errors['body'] = 'Передайте хотя бы одно поле';
        if ($errors) throw new RequestError(422, 'Ошибка валидации', $errors);
        return $clean;
    }

    protected function replyList(array $rows): never
    {
        $page = $this->queryNumber('page', 1, PHP_INT_MAX);
        $limit = $this->queryNumber('limit', 10, 100);
        header('X-Total-Count: ' . count($rows));
        if (isset($_GET['page']) || isset($_GET['limit'])) {
            header('X-Page: ' . $page);
            header('X-Limit: ' . $limit);
            $last = max(1, (int) ceil(count($rows) / $limit));
            $rows = $page > $last ? [] : array_slice($rows, ($page - 1) * $limit, $limit);
        }
        jsonResponse(array_values($rows));
    }

    protected function replyClasses(array $filters, ?int $trainer): never
    {
        $page = $this->queryNumber('page', 1, PHP_INT_MAX);
        $limit = $this->queryNumber('limit', 10, 100);
        $paged = isset($_GET['page']) || isset($_GET['limit']);
        $result = \App\Models\ReadCache::classes($filters, $trainer, $paged ? $page : null, $limit);
        header('X-Total-Count: ' . $result['total']);
        if ($paged) {
            header('X-Page: ' . $page);
            header('X-Limit: ' . $limit);
        }
        jsonResponse($result['rows']);
    }

    protected function queryNumber(string $name, int $default, int $max): int
    {
        $value = filter_var($_GET[$name] ?? $default, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($value === false) throw new RequestError(422, 'Некорректный параметр', [$name => 'Недопустимое целое число']);
        return $value;
    }

    protected function queryString(string $name): string
    {
        $value = $_GET[$name] ?? '';
        if (!is_string($value)) throw new RequestError(422, 'Некорректный параметр', [$name => 'Ожидается строка']);
        return trim($value);
    }
}
