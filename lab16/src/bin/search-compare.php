<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__)); define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\Search;

$queries=['тренировки','тренеровка','спина здоровая','Смирнова','корпуса','Пилатес','выносливость','несуществующееслово'];
$samples=[];
foreach ($queries as $q) {
    $row=['query'=>$q];
    foreach (['postgres','search'] as $method) {
        Search::$method($q); // один прогрев перед серией
        $times=[];$found=0;
        for ($i=0;$i<5;$i++) {
            $start=microtime(true);$r=Search::$method($q);$times[]=(microtime(true)-$start)*1000;
            $found=$r['total'];
        }
        $row[$method]=['total'=>$found,'ms'=>round(array_sum($times)/count($times),2),
            'first'=>$r['results'][0]['title']??null];
    }
    $samples[]=$row;
}
if (in_array('--json',$argv,true)) {echo json_encode($samples,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL;exit;}
echo "Запрос | ILIKE найдено | ILIKE мс | OpenSearch найдено | OpenSearch мс\n";
foreach ($samples as $r) printf("%s | %d | %.2f | %d | %.2f\n",$r['query'],$r['postgres']['total'],$r['postgres']['ms'],$r['search']['total'],$r['search']['ms']);
