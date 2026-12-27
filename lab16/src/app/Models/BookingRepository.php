<?php
declare(strict_types=1);
namespace App\Models;

use App\Core\{Pg, RequestError};

final class BookingRepository
{
    public function change(int $id, int $client, bool $cancel): array
    {
        return Pg::transaction(function () use ($id,$client,$cancel): array {
            Pg::query('SELECT id FROM classes WHERE id=? FOR UPDATE', [$id]);
            $repo = new ClassRepository();
            $class = $repo->find($id,$client);
            if (!$class['upcoming']) throw new RequestError(409, 'Запись на это занятие закрыта');
            if ($cancel) {
                $booking = Pg::one("UPDATE bookings SET status='cancelled' WHERE class_id=? AND client_id=?
                    AND status='confirmed' RETURNING *", [$id,$client]);
                if (!$booking) throw new RequestError(404, 'Подтверждённая запись не найдена');
            } else {
                $pass = Pg::one("SELECT id FROM memberships WHERE client_id=? AND status='active'
                    AND start_date<=CURRENT_DATE AND end_date>=? ORDER BY end_date DESC LIMIT 1", [$client,$class['date']]);
                if (!$pass) throw new RequestError(403, 'Для записи нужен действующий абонемент на дату занятия');
                if ($class['myBooking']) throw new RequestError(409, 'Вы уже записаны');
                if ($class['freeSeats'] <= 0) throw new RequestError(409, 'На занятии нет свободных мест');
                $booking = Pg::one('INSERT INTO bookings(class_id,client_id,membership_id) VALUES (?,?,?) RETURNING *', [$id,$client,$pass['id']]);
            }
            return ['booking'=>$booking,'class'=>$repo->find($id,$client)];
        });
    }

    public function forClient(int $client): array
    {
        $records = Pg::query('SELECT id,class_id,status FROM bookings WHERE client_id=? ORDER BY created_at DESC,id DESC', [$client])->fetchAll();
        $repo = new ClassRepository();
        foreach ($records as &$record) $record['class'] = $repo->find($record['class_id'],$client);
        return $records;
    }

    public function membership(int $client): array
    {
        return ['client'=>Pg::one('SELECT id,name,email,phone FROM clients WHERE id=?', [$client]),
            'membership'=>Pg::one('SELECT id,type,status,price,start_date AS "startDate",end_date AS "endDate"
                FROM memberships WHERE client_id=? ORDER BY end_date DESC,id DESC LIMIT 1', [$client])];
    }

    public function participants(int $id,int $trainer): array
    {
        if ((new ClassRepository())->find($id)['trainerId'] !== $trainer) throw new RequestError(403, 'Занятие другого тренера');
        return Pg::query("SELECT c.id,c.name,b.status FROM bookings b JOIN clients c ON c.id=b.client_id
            WHERE b.class_id=? AND b.status='confirmed' ORDER BY c.name,c.id", [$id])->fetchAll();
    }
}
