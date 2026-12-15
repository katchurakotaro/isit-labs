<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Json;
use App\Core\RequestError;
use App\Models\{ClassRepository as Classes, FitnessStore};

final class ClassApiController extends ApiController
{
    public function index(): void
    {
        $rows = (new Classes())->all();
        $status = $this->queryString('status');
        $trainerId = isset($_GET['trainerId']) ? $this->queryNumber('trainerId', 1, PHP_INT_MAX) : null;
        $search = $this->queryString('q');
        if ($status !== '' && !isset(Classes::STATUSES[$status])) {
            throw new RequestError(422, 'Некорректный параметр', ['status' => 'Допустимо active или done']);
        }
        $rows = array_filter($rows, fn($row) => (!$status || $row['status'] === $status)
            && (!$trainerId || $row['trainerId'] === $trainerId)
            && ($search === '' || preg_match('~' . preg_quote($search, '~') . '~iu', $row['title']) === 1));
        $sort = $this->queryString('sort');
        if ($sort !== '') {
            $field = ltrim($sort, '-');
            if (!in_array($sort, [$field, '-' . $field], true) || !in_array($field, ['id', 'date', 'capacity'], true)) {
                throw new RequestError(422, 'Некорректный параметр', ['sort' => 'Допустимо id, date, capacity с необязательным минусом']);
            }
            $direction = str_starts_with($sort, '-') ? -1 : 1;
            usort($rows, fn($a, $b) => $direction * (($a[$field] <=> $b[$field]) ?: ($a['id'] <=> $b['id'])));
        }
        $this->replyList(array_map([$this, 'publicCard'], $rows));
    }

    public function show(string $id): void
    {
        $row = Classes::card((new FitnessStore())->read(), $this->id($id));
        if (!$row) throw new RequestError(404, 'Занятие не найдено');
        jsonResponse($this->publicCard($row));
    }

    public function store(): void
    {
        $body = $this->validate(Json::object());
        $row = (new Classes())->saveCard(fn() => $body, null);
        header('Location: ' . route('api.classes.show', ['id' => $row['id']]));
        jsonResponse($this->publicCard($row), 201);
    }

    public function update(string $id): void
    {
        $id = $this->id($id);
        $partial = $_SERVER['REQUEST_METHOD'] === 'PATCH';
        $body = $this->validate(Json::object(), $partial);
        $row = (new Classes())->saveCard(function (array $current) use ($body, $partial): array {
            $input = $partial ? array_replace(array_intersect_key($current, $this->rules()), $body) : $body;
            $this->validateTimes($input);
            return $input;
        }, $id);
        jsonResponse($this->publicCard($row));
    }

    public function delete(string $id): void
    {
        (new Classes())->delete($this->id($id));
        jsonResponse(null, 204);
    }

    private function publicCard(array $row): array
    {
        unset($row['classId'], $row['myBooking']);
        return $row;
    }

    private function validate(array $body, bool $partial = false): array
    {
        $input = $this->fields($body, $this->rules(), $partial);
        if (!$partial) $this->validateTimes($input);
        return $input;
    }

    private function validateTimes(array $input): void
    {
        if ($input['startTime'] >= $input['endTime']) {
            throw new RequestError(422, 'Ошибка валидации', ['endTime' => 'Окончание должно быть позже начала']);
        }
    }

    private function rules(): array
    {
        $time = fn($value) => is_string($value) && preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $value);
        return [
            'title' => [fn($v) => $this->text($v, 3, 80), 'Введите от 3 до 80 символов'],
            'type' => [fn($v) => is_string($v) && isset(Classes::TYPES[$v]), 'Допустимо group или individual'],
            'trainerId' => [fn($v) => is_int($v) && $v > 0, 'Ожидается положительный ID тренера'],
            'capacity' => [fn($v) => is_int($v) && $v >= 1 && $v <= 100, 'Укажите от 1 до 100 мест'],
            'description' => [fn($v) => $this->text($v, 1, 500), 'Введите от 1 до 500 символов'],
            'date' => [static function ($v) {
                if (!is_string($v) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $v, $m)) return false;
                return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
            }, 'Ожидается календарная дата YYYY-MM-DD'],
            'startTime' => [$time, 'Ожидается время HH:MM'],
            'endTime' => [$time, 'Ожидается время HH:MM'],
            'room' => [fn($v) => in_array($v, Classes::ROOMS, true), 'Укажите существующий зал'],
            'status' => [fn($v) => is_string($v) && isset(Classes::STATUSES[$v]), 'Допустимо active или done'],
        ];
    }
}
