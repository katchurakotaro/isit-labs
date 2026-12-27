<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__)); define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\Pg;
if ((int)Pg::one('SELECT count(*) AS n FROM classes')['n']>6) throw new RuntimeException('Сначала выполните reset-db.php в учебной базе');
$start=microtime(true);
Pg::db()->exec(file_get_contents(BASE_PATH.'/sql/searchdata.sql'));
Pg::db()->exec('ANALYZE classes; ANALYZE schedule;');
printf("Занятий в базе: %d; загрузка %.2f с\n",Pg::one('SELECT count(*) AS n FROM classes')['n'],microtime(true)-$start);
