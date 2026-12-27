<?php
declare(strict_types=1);
namespace App\Core;
final class CountedStatement extends \PDOStatement
{
    protected function __construct() {}
    public function execute(?array $params=null): bool
    {
        ++CountedPDO::$queries;
        return parent::execute($params);
    }
}
