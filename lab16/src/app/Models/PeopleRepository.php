<?php
declare(strict_types=1);
namespace App\Models;

use App\Core\{Pg, RequestError};

final class PeopleRepository
{
    private array $columns;
    public function __construct(private string $table)
    {
        $this->columns = match ($table) {
            'trainers' => ['name','specialty'],
            'clients' => ['name','email','phone'],
            default => throw new \LogicException('Unknown table'),
        };
    }

    public function all(): array
    {
        return Pg::query("SELECT * FROM {$this->table} ORDER BY id")->fetchAll();
    }

    public function find(int $id): array
    {
        return Pg::one("SELECT * FROM {$this->table} WHERE id=?", [$id]) ?? throw new RequestError(404, 'Запись не найдена');
    }

    public function save(array $fields, ?int $id): array
    {
        $fields = array_intersect_key($fields, array_flip($this->columns));
        if (isset($fields['email'])) $fields['email'] = strtolower($fields['email']);
        $names = array_keys($fields);
        $values = array_values($fields);
        if ($id === null) {
            $columns = implode(',', $names);
            $marks = implode(',', array_fill(0, count($names), '?'));
            return Pg::one("INSERT INTO {$this->table} ($columns) VALUES ($marks) RETURNING *", $values);
        }
        $sets = implode(',', array_map(fn($name) => "$name=?", $names));
        return Pg::one("UPDATE {$this->table} SET $sets WHERE id=? RETURNING *", [...$values,$id])
            ?? throw new RequestError(404, 'Запись не найдена');
    }

    public function delete(int $id): void
    {
        if (!Pg::query("DELETE FROM {$this->table} WHERE id=?", [$id])->rowCount()) throw new RequestError(404, 'Запись не найдена');
    }
}
