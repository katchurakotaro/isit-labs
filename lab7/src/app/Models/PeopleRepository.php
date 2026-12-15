<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\RequestError;

final class PeopleRepository
{
    public function __construct(private string $resource, private FitnessStore $store = new FitnessStore()) {}

    public function all(): array
    {
        return $this->store->read()[$this->resource];
    }

    public function find(int $id): array
    {
        return ClassRepository::findBy($this->all(), 'id', $id)
            ?? throw new RequestError(404, 'Запись не найдена');
    }

    public function save(array $fields, ?int $id, bool $partial = false): array
    {
        return $this->store->change(function (array &$data) use ($fields, $id, $partial): array {
            $rows = &$data[$this->resource];
            $current = $id === null ? [] : ClassRepository::findBy($rows, 'id', $id);
            if ($current === null) throw new RequestError(404, 'Запись не найдена');
            $changes = $partial ? array_replace($current, $fields) : $fields;
            if (isset($changes['email'])) {
                $changes['email'] = strtolower($changes['email']);
                foreach ($rows as $row) {
                    if ($row['id'] !== $id && strtolower($row['email'] ?? '') === $changes['email']) {
                        throw new RequestError(409, 'Такой email уже используется', ['email' => 'Должен быть уникальным']);
                    }
                }
            }
            if ($id === null) {
                $counter = $this->resource === 'trainers' ? 'nextTrainerId' : 'nextClientId';
                $data[$counter] ??= max(0, ...array_column($rows, 'id')) + 1;
                $new = ['id' => $data[$counter]++] + $changes;
                $rows[] = $new;
                return $new;
            }
            $updated = ['id' => $id] + $changes;
            foreach ($rows as &$row) {
                if ($row['id'] === $id) {
                    $row = $updated;
                    break;
                }
            }
            return $updated;
        });
    }

    public function delete(int $id): void
    {
        $this->store->change(function (array &$data) use ($id): void {
            $rows = &$data[$this->resource];
            if (!ClassRepository::findBy($rows, 'id', $id)) throw new RequestError(404, 'Запись не найдена');
            $linked = $this->resource === 'trainers'
                ? $id === 2 || ClassRepository::findBy($data['classes'], 'trainerId', $id)
                : in_array($id, [1, 2], true) || ClassRepository::findBy($data['bookings'], 'clientId', $id)
                    || ClassRepository::findBy($data['memberships'], 'clientId', $id);
            if ($linked) throw new RequestError(409, 'У записи есть связанные данные или учебный профиль');
            $rows = array_values(array_filter($rows, fn($row) => $row['id'] !== $id));
        });
    }
}
