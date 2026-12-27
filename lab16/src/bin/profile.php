<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\Pg;
$options=getopt('',['url:','explain']);
$base=$options['url']??'http://127.0.0.1:8000';
function request(string $path,?string $token=null,?array $data=null): array {
    global $base;
    $headers=[];$ch=curl_init($base.$path);$h=['Accept: application/json','X-Cache-Mode: off'];
    if($token)$h[]='Authorization: Bearer '.$token;
    if($data!==null){$h[]='Content-Type: application/json';curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($data));}
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>$h,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>180,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$headers){
        if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$headers[strtolower($k)]=trim($v);}return strlen($line);
    }]);
    $start=microtime(true);$body=curl_exec($ch);$ms=(microtime(true)-$start)*1000;
    if($body===false||curl_getinfo($ch,CURLINFO_HTTP_CODE)!==200)throw new RuntimeException('HTTP failure '.$path.' '.curl_error($ch));
    curl_close($ch);
    return [$ms,strlen($body),(int)($headers['x-db-queries']??-1),$body,$headers];
}
function stats(array $values): array {
    sort($values);$n=count($values);
    return [array_sum($values)/$n,$values[(int)ceil(.95*$n)-1],max($values)];
}
echo 'Строк classes: '.Pg::one('SELECT count(*) n FROM classes')['n'].PHP_EOL;
$token=json_decode(request('/api/auth/login',null,['email'=>'admin@ritm.test','password'=>'123456'])[3],true)['token'];
$cases=['Кто я'=>'/api/auth/me','Занятия тренера 2'=>'/api/trainers/2/classes',
    'Поиск по названию'=>'/api/classes?q='.rawurlencode('№499991').'&page=1&limit=10',
    'Расписание по дате'=>'/api/classes?date=2024-01-01&page=1&limit=10&sort=date'];
echo "Запрос | среднее мс | p95 мс | максимум мс | SQL | байт | всего\n";
foreach($cases as $title=>$path){
    request($path,$token);$all=[];$last=null;
    for($i=0;$i<3;$i++){$last=request($path,$token);$all[]=$last[0];}
    [$avg,$p95,$max]=stats($all);
    printf("%s | %.2f | %.2f | %.2f | %d | %d | %s\n",$title,$avg,$p95,$max,$last[2],$last[1],$last[4]['x-total-count']??'—');
}
if(isset($options['explain'])){
    $queries=[
        'Название'=>"SELECT id FROM classes WHERE title COLLATE \"und-x-icu\" ILIKE '%№499991%'",
        'Дата'=>"SELECT class_id FROM schedule WHERE class_date=DATE '2024-01-01' ORDER BY start_time LIMIT 10",
        'Тренер'=>"SELECT id FROM classes WHERE trainer_id=2 ORDER BY id LIMIT 10",
    ];
    foreach($queries as $name=>$sql){
        echo "\nEXPLAIN $name\n";
        foreach(Pg::db()->query('EXPLAIN (ANALYZE, BUFFERS) '.$sql)->fetchAll() as $row)echo $row['QUERY PLAN'].PHP_EOL;
    }
}
