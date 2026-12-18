<?php
declare(strict_types=1);
namespace App\Core;

use PDO;
use PDOStatement;

final class Pg
{
    public static function db(): PDO
    {
        static $db;
        if (!$db) {
            $db = Database::connection();
            $db->exec("SET search_path = fitness_lab12, public; SET TIME ZONE 'Europe/Moscow'");
        }
        return $db;
    }

    public static function query(string $sql, array $values = []): PDOStatement
    {
        $query = self::db()->prepare($sql);
        foreach ($values as $key => $value) {
            $type = match (true) {
                is_int($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR
            };
            $query->bindValue(is_int($key) ? $key + 1 : $key, $value, $type);
        }
        $query->execute();
        return $query;
    }

    public static function one(string $sql, array $values = []): ?array
    {
        return self::query($sql, $values)->fetch() ?: null;
    }

    public static function transaction(callable $action): mixed
    {
        $db = self::db();
        $db->beginTransaction();
        try {
            $result = $action();
            $db->commit();
            return $result;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
