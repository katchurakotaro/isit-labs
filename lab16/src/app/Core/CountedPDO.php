<?php
declare(strict_types=1);
namespace App\Core;
final class CountedPDO extends \PDO
{
    public static int $queries=0;
    public function query(string $query, ?int $fetchMode=null, mixed ...$args): \PDOStatement|false
    {
        ++self::$queries;
        return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$args);
    }
    public function exec(string $statement): int|false
    {
        if (!str_starts_with($statement,'SET search_path')) ++self::$queries;
        return parent::exec($statement);
    }
}
