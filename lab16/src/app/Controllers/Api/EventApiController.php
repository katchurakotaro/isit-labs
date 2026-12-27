<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\{Events, RequestError};
use App\Models\EventRepository;

final class EventApiController extends ApiController
{
    public function index(): void
    {
        requireRole('admin');
        $filters = [];
        foreach (['type','from','to','request_id'] as $key) {
            $filters[$key] = $this->queryString($key);
        }
        if ($filters['type'] !== '' && !isset(Events::TYPES[$filters['type']])) {
            throw new RequestError(422, 'Неизвестный тип события');
        }
        if ($filters['request_id'] !== '' && !preg_match('/\A[a-f0-9]{16}\z/', $filters['request_id'])) {
            throw new RequestError(422, 'Неверный номер запроса');
        }
        foreach (['from','to'] as $key) {
            if ($filters[$key] !== '' && (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $filters[$key], $m)
                || !checkdate((int)$m[2],(int)$m[3],(int)$m[1]))) {
                throw new RequestError(422, 'Некорректная дата');
            }
        }
        if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) {
            throw new RequestError(422, 'Начало периода позже конца');
        }
        $filters['user_id'] = isset($_GET['user_id']) ? $this->queryNumber('user_id',1,2147483647) : null;
        $sort = $this->queryString('sort') ?: '-time';
        if (!in_array($sort,['time','-time'],true)) throw new RequestError(422, 'Неверная сортировка');
        $limit = $this->queryNumber('limit',50,500);
        $offset = filter_var($_GET['offset'] ?? '0', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>2147483647]]);
        if ($offset === false) throw new RequestError(422,'Неверное смещение');
        $result = (new EventRepository())->search($filters,$sort,$limit,$offset);
        header('X-Total-Count: ' . $result['total']);
        jsonResponse($result['rows']);
    }

    public function debug(): void
    {
        requireRole('admin');
        if (!config('queue_debug')) throw new RequestError(404,'Маршрут отсутствует');
        throw new \RuntimeException('Учебная ошибка');
    }
}
