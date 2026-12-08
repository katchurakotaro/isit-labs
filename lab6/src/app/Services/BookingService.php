<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\RequestError;
use App\Models\ClassRepository;
use App\Models\FitnessStore;

final class BookingService
{
    public function __construct(private FitnessStore $store = new FitnessStore()) {}

    public function change(int $id, int $clientId, bool $cancel): void
    {
        $this->store->change(function (array &$data) use ($id, $clientId, $cancel): void {
            $class = ClassRepository::card($data, $id, $clientId);
            if (!$class) throw new RequestError(404, 'Занятие не найдено');
            if (!$class['upcoming']) throw new RequestError(409, 'Запись на это занятие закрыта');
            if ($cancel) {
                if (!$class['myBooking']) throw new RequestError(404, 'У вас нет подтверждённой записи');
                foreach ($data['bookings'] as &$row) {
                    if ($row['id'] === $class['myBooking']['id']) $row['status'] = 'cancelled';
                }
                return;
            }
            $pass = ClassRepository::findBy($data['memberships'], 'clientId', $clientId);
            if (!$pass || $pass['status'] !== 'active' || $pass['startDate'] > date('Y-m-d') || $pass['endDate'] < $class['date']) {
                throw new RequestError(403, 'Для записи нужен действующий абонемент на дату занятия');
            }
            if ($class['myBooking']) throw new RequestError(409, 'Вы уже записаны на это занятие');
            if ($class['freeSeats'] <= 0) throw new RequestError(409, 'На занятии нет свободных мест');
            $data['bookings'][] = [
                'id' => $data['nextBookingId']++, 'classId' => $id, 'clientId' => $clientId,
                'status' => 'confirmed', 'createdAt' => date(DATE_ATOM),
            ];
        });
    }
}
