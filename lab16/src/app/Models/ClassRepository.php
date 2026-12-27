<?php
declare(strict_types=1);
namespace App\Models;

use App\Core\{Pg, RequestError};

final class ClassRepository
{
    public const TYPES = ['group' => 'Групповое', 'individual' => 'Индивидуальное'];
    public const STATUSES = ['active' => 'Активно', 'done' => 'Проведено'];
    public const ROOMS = ['Зал 1', 'Зал 2', 'Зал 3'];

    private const CARD = 'SELECT id,trainer_id AS "trainerId",title,type,capacity,description,trainer,
        schedule_id AS "scheduleId",class_date AS date,to_char(start_time,\'HH24:MI\') AS "startTime",
        to_char(end_time,\'HH24:MI\') AS "endTime",room,status,free_seats AS "freeSeats",
        (status=\'active\' AND (class_date+start_time)>localtimestamp) AS upcoming FROM class_overview';

    public function page(array $filters, ?int $trainer, ?int $page, int $limit): array
    {
        $conditions = [];
        $params = [];
        foreach (['status'=>'status','type'=>'type','date'=>'class_date','trainer'=>'trainer_id'] as $key => $column) {
            $value = $key === 'trainer' ? $trainer : ($filters[$key] ?? '');
            if ($value === '' || $value === null) continue;
            $conditions[] = "$column=?";
            $params[] = $value;
        }
        if (($filters['q'] ?? '') !== '') {
            $pattern = '%' . strtr($filters['q'], ['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']) . '%';
            $conditions[] = 'id IN (
                SELECT id FROM classes WHERE title COLLATE "und-x-icu" ILIKE ?
                UNION SELECT c.id FROM classes c JOIN trainers t ON t.id=c.trainer_id WHERE t.name COLLATE "und-x-icu" ILIKE ?
                UNION SELECT class_id FROM schedule WHERE room COLLATE "und-x-icu" ILIKE ?
            )';
            array_push($params, $pattern, $pattern, $pattern);
        }
        $order = ['id'=>'id ASC','-id'=>'id DESC','date'=>'class_date ASC,id ASC','-date'=>'class_date DESC,id DESC',
            'capacity'=>'capacity ASC,id ASC','-capacity'=>'capacity DESC,id DESC'];
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $sql = self::CARD . $where . ' ORDER BY ' . $order[$filters['sort'] ?? '-id'];
        if ($page === null) {
            $rows = Pg::query($sql, $params)->fetchAll();
            $total = count($rows);
        } else {
            $total = (int) Pg::one('SELECT count(*) AS n FROM class_overview' . $where, $params)['n'];
            $last = max(1, (int) ceil($total / $limit));
            $rows = $page > $last ? [] : Pg::query(
                $sql . ' LIMIT ? OFFSET ?', [...$params, $limit, ($page - 1) * $limit]
            )->fetchAll();
        }
        $client = actor()['client_id'];
        $bookings = $client === null ? [] : array_column(Pg::query(
            "SELECT id,class_id FROM bookings WHERE client_id=? AND status='confirmed'", [$client]
        )->fetchAll(), 'id', 'class_id');
        foreach ($rows as &$row) {
            $row['myBooking'] = isset($bookings[$row['id']]) ? ['id'=>$bookings[$row['id']]] : null;
        }
        return ['rows' => $rows, 'total' => $total];
    }

    public function find(int $id, ?int $client = null): array
    {
        $row = Pg::one(self::CARD . ' WHERE id=?', [$id]) ?? throw new RequestError(404, 'Занятие не найдено');
        $row['myBooking'] = $client === null ? null : Pg::one(
            "SELECT id FROM bookings WHERE class_id=? AND client_id=? AND status='confirmed'", [$id,$client]);
        return $row;
    }

    public function saveCard(callable $prepare, ?int $id): array
    {
        return Pg::transaction(function () use ($prepare,$id): array {
            // Занятия и слоты обновляются вместе. Блокировка сериализует проверку пересечений.
            Pg::db()->exec('LOCK TABLE classes IN SHARE ROW EXCLUSIVE MODE');
            if ($id !== null) Pg::query('SELECT id FROM classes WHERE id=? FOR UPDATE', [$id]);
            $data = $prepare($id === null ? null : $this->find($id));
            if (!Pg::one('SELECT id FROM trainers WHERE id=?', [$data['trainerId']])) {
                throw new RequestError(422, 'Ошибка валидации', ['trainerId'=>'Тренер не найден']);
            }
            if ($id !== null && Pg::one("SELECT count(*) AS n FROM bookings WHERE class_id=? AND status='confirmed'", [$id])['n'] > $data['capacity']) {
                throw new RequestError(409, 'Вместимость меньше числа подтверждённых записей');
            }
            if ($data['status'] === 'active' && Pg::one("SELECT 1 FROM schedule s JOIN classes c ON c.id=s.class_id
                WHERE s.status='active' AND s.class_id<>? AND s.class_date=? AND s.start_time<? AND s.end_time>?
                  AND (s.room=? OR c.trainer_id=?) LIMIT 1",
                [$id ?? 0,$data['date'],$data['endTime'],$data['startTime'],$data['room'],$data['trainerId']])) {
                throw new RequestError(409, 'Зал или тренер уже занят в это время');
            }
            $class = [$data['trainerId'],$data['title'],$data['type'],$data['capacity'],$data['description']];
            $slot = [$data['date'],$data['startTime'],$data['endTime'],$data['room'],$data['status']];
            if ($id === null) {
                $id = Pg::one('INSERT INTO classes(trainer_id,title,type,capacity,description) VALUES (?,?,?,?,?) RETURNING id', $class)['id'];
                Pg::query('INSERT INTO schedule(class_date,start_time,end_time,room,status,class_id) VALUES (?,?,?,?,?,?)', [...$slot,$id]);
            } else {
                Pg::query('UPDATE classes SET trainer_id=?,title=?,type=?,capacity=?,description=? WHERE id=?', [...$class,$id]);
                Pg::query('UPDATE schedule SET class_date=?,start_time=?,end_time=?,room=?,status=? WHERE class_id=?', [...$slot,$id]);
            }
            return $this->find($id);
        });
    }

    public function delete(int $id): void
    {
        if (!Pg::query('DELETE FROM classes WHERE id=?', [$id])->rowCount()) throw new RequestError(404, 'Занятие не найдено');
    }
}
