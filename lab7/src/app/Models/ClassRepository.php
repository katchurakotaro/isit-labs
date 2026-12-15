<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\RequestError;

final class ClassRepository
{
    public const TYPES = ['group' => 'Групповое', 'individual' => 'Индивидуальное'];
    public const STATUSES = ['active' => 'Активно', 'done' => 'Проведено'];
    public const ROOMS = ['Зал 1', 'Зал 2', 'Зал 3'];

    public function __construct(private FitnessStore $store = new FitnessStore()) {}

    public static function findBy(array $rows, string $field, int $id): ?array
    {
        foreach ($rows as $row) {
            if ($row[$field] === $id) return $row;
        }
        return null;
    }

    public static function enrolled(array $data, int $id): array
    {
        return array_filter($data['bookings'], fn($row) => $row['classId'] === $id && $row['status'] === 'confirmed');
    }

    public static function upcoming(array $slot): bool
    {
        return $slot['status'] === 'active' && new \DateTimeImmutable($slot['date'] . ' ' . $slot['startTime']) > new \DateTimeImmutable();
    }

    public static function card(array $data, int $id, int $clientId = 0): ?array
    {
        $item = self::findBy($data['classes'], 'id', $id);
        $slot = self::findBy($data['schedule'], 'classId', $id);
        if (!$item || !$slot) return null;
        $bookings = self::enrolled($data, $id);
        return $item + array_diff_key($slot, ['id' => true]) + [
            'scheduleId' => $slot['id'],
            'trainer' => self::findBy($data['trainers'], 'id', $item['trainerId'])['name'],
            'freeSeats' => $item['capacity'] - count($bookings),
            'upcoming' => self::upcoming($slot),
            'myBooking' => self::findBy($bookings, 'clientId', $clientId),
        ];
    }

    public function all(): array
    {
        $data = $this->store->read();
        return array_map(fn($row) => self::card($data, $row['id']), $data['classes']);
    }

    public function save(array $input, ?int $id): int
    {
        return $this->saveCard(fn() => $input, $id)['id'];
    }

    public function saveCard(callable $prepare, ?int $id): array
    {
        return $this->store->change(function (array &$data) use ($prepare, $id): array {
            $current = $id === null ? null : self::card($data, $id);
            if ($id !== null && !$current) throw new RequestError(404, 'Занятие не найдено');
            $input = $prepare($current);
            if (!self::findBy($data['trainers'], 'id', $input['trainerId'])) {
                throw new RequestError(422, 'Ошибка валидации', ['trainerId' => 'Тренер не найден']);
            }
            if (count(self::enrolled($data, $id ?? 0)) > $input['capacity']) {
                throw new RequestError(409, 'Вместимость меньше числа подтверждённых записей');
            }
            foreach ($data['schedule'] as $slot) {
                if ($input['status'] !== 'active' || $slot['status'] !== 'active' || $slot['classId'] === $id
                    || $slot['date'] !== $input['date'] || $slot['startTime'] >= $input['endTime']
                    || $slot['endTime'] <= $input['startTime']) continue;
                $other = self::findBy($data['classes'], 'id', $slot['classId']);
                if ($slot['room'] === $input['room'] || $other['trainerId'] === $input['trainerId']) {
                    throw new RequestError(409, 'Зал или тренер уже занят в это время');
                }
            }
            $class = array_intersect_key($input, array_flip(['title','type','trainerId','capacity','description']));
            $slot = array_diff_key($input, $class);
            if ($id === null) {
                $id = $data['nextClassId']++;
                array_unshift($data['classes'], ['id' => $id] + $class);
                array_unshift($data['schedule'], ['id' => $data['nextScheduleId']++, 'classId' => $id] + $slot);
            } else {
                foreach ($data['classes'] as &$row) {
                    if ($row['id'] === $id) $row = ['id' => $id] + $class;
                }
                unset($row);
                foreach ($data['schedule'] as &$row) {
                    if ($row['classId'] === $id) $row = ['id' => $row['id'], 'classId' => $id] + $slot;
                }
            }
            return self::card($data, $id);
        });
    }

    public function delete(int $id): void
    {
        $this->store->change(function (array &$data) use ($id): void {
            if (!self::card($data, $id)) throw new RequestError(404, 'Занятие не найдено');
            if (self::findBy($data['bookings'], 'classId', $id)) {
                throw new RequestError(409, 'Занятие с историей записей нельзя удалить');
            }
            $data['classes'] = array_values(array_filter($data['classes'], fn($row) => $row['id'] !== $id));
            $data['schedule'] = array_values(array_filter($data['schedule'], fn($row) => $row['classId'] !== $id));
        });
    }
}
