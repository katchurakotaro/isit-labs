<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Json;
use App\Core\Events;
use App\Jobs\Jobs;
use App\Core\RequestError;
use App\Models\ClassRepository as Classes;
use App\Models\ReadCache;

final class ClassApiController extends ApiController
{
    public function mine(): void
    {
        requireRole('trainer');
        $this->index();
    }

    public function index(): void
    {
        $filters = [];
        foreach (['status','type','date','q','sort'] as $key) $filters[$key] = $this->queryString($key);
        $trainer = actor()['role'] === 'trainer' ? actor()['trainer_id'] : null;
        if ($trainer === null && isset($_GET['trainerId'])) $trainer = $this->queryNumber('trainerId', 1, PHP_INT_MAX);
        if (($filters['status'] && !isset(Classes::STATUSES[$filters['status']]))
            || ($filters['type'] && !isset(Classes::TYPES[$filters['type']]))) {
            throw new RequestError(422, 'Недопустимый статус или тип');
        }
        if ($filters['date'] && !$this->rules()['date'][0]($filters['date'])) {
            throw new RequestError(422, 'Некорректная дата', ['date'=>'Ожидается YYYY-MM-DD']);
        }
        $filters['sort'] = $filters['sort'] ?: '-id';
        if (!in_array($filters['sort'], ['id','-id','date','-date','capacity','-capacity'], true)) {
            throw new RequestError(422, 'Недопустимая сортировка');
        }
        $this->replyClasses($filters, $trainer);
    }

    public function show(string $id): void
    {
        $row = ReadCache::card($this->id($id), actor()['client_id']);
        if (actor()['role'] === 'trainer' && $row['trainerId'] !== actor()['trainer_id']) {
            throw new RequestError(403, 'Занятие другого тренера');
        }
        jsonResponse($row);
    }

    public function store(): void
    {
        requireRole('admin');
        $body = $this->validate(Json::object());
        $row = (new Classes())->saveCard(fn() => $body, null);
        ReadCache::classChanged($row['id']);
        Jobs::dispatch('search_index',['class_id'=>$row['id']]);
        Events::log('class_created','Создано занятие',['entity_type'=>'class','entity_id'=>$row['id']]);
        header('Location: ' . route('api.classes.show', ['id' => $row['id']]));
        jsonResponse($row, 201);
    }

    public function update(string $id): void
    {
        requireRole('admin');
        $id = $this->id($id);
        $partial = $_SERVER['REQUEST_METHOD'] === 'PATCH';
        $body = $this->validate(Json::object(), $partial);
        $previousStatus = null;
        $changed = [];
        $row = (new Classes())->saveCard(function (array $current) use ($body, $partial, &$previousStatus, &$changed): array {
            $previousStatus = $current['status'];
            $input = $partial ? array_replace(array_intersect_key($current, $this->rules()), $body) : $body;
            $this->validateTimes($input);
            foreach ($input as $key=>$value) if ($current[$key] !== $value) $changed[]=$key;
            return $input;
        }, $id);
        ReadCache::classChanged($id);
        Jobs::dispatch('search_index',['class_id'=>$id]);
        Events::log('class_updated','Изменено занятие',['entity_type'=>'class','entity_id'=>$id,
            'details'=>['changed'=>$changed,'status'=>[$previousStatus,$row['status']]]]);
        if ($previousStatus !== $row['status']) {
            $job = Jobs::dispatch('notification', [
                'title'=>$row['title'], 'status'=>$row['status'], 'trainer'=>$row['trainerId'],
            ]);
            if ($job !== null) header('X-Job-Id: ' . $job);
        }
        jsonResponse($row);
    }

    public function delete(string $id): void
    {
        requireRole('admin');
        $id = $this->id($id);
        (new Classes())->delete($id);
        ReadCache::classChanged($id);
        Jobs::dispatch('search_index',['class_id'=>$id]);
        Events::log('class_deleted','Удалено занятие',['entity_type'=>'class','entity_id'=>$id]);
        jsonResponse(null, 204);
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
