<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__)); define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\Search;

$r=Search::reindexAll();
printf("Индекс: %s; проиндексировано %d занятий за %.3f с (%.0f/с); удалено старых: %d\n",
$r['index'],$r['count'],$r['seconds'],$r['count']/max(.001,$r['seconds']),count($r['removed']));
