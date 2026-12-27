<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\{Pg,Queue,ClickHouse};
use App\Jobs\EventsExportJob;
$options=getopt('',['url:','skip-search','skip-analytics']);$base=$options['url']??'http://127.0.0.1:8000';
$passed=0;
function check(string $name,bool $ok):void{global $passed;if(!$ok)throw new RuntimeException('FAIL '.$name);++$passed;echo "PASS $name\n";}
function call(string $method,string $path,?string $token=null,?array $data=null,?string $url=null):array {
    global $base;$h=['Content-Type: application/json'];
    if($token)$h[]='Authorization: Bearer '.$token;
    $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$h),'ignore_errors'=>true,'timeout'=>35,'content'=>$data===null?'':json_encode($data,JSON_UNESCAPED_UNICODE)]]);
    $raw=@file_get_contents(($url??$base).$path,false,$ctx);
    if($raw===false)throw new RuntimeException('HTTP недоступен: '.$path);
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);$headers=[];
    foreach($http_response_header as $line)if(str_contains($line,': ')){[$k,$v]=explode(': ',$line,2);$headers[strtolower($k)]=$v;}
    return [(int)$m[1],json_decode($raw,true),$headers,$raw];
}
function login(string $email,?string $url=null):string {
    $r=call('POST','/api/auth/login',null,['email'=>$email,'password'=>'123456'],$url);
    check('Вход '.$email,$r[0]===200);return $r[1]['token'];
}
function script(array $args,array $extra=[]):string{
    $p=proc_open([PHP_BINARY,...$args],[1=>['pipe','w'],2=>['pipe','w']],$pipes,BASE_PATH,array_replace(getenv(),$extra));
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($p)!==0)throw new RuntimeException($out.$err);return $out;
}
function worker(string $queue='default',array $extra=[]):string{return script(['bin/worker.php','--queue='.$queue,'--until-empty'],$extra);}
function withServer(array $env,callable $fn):void {
    $s=stream_socket_server('tcp://127.0.0.1:0');$port=(int)explode(':',stream_socket_get_name($s,false))[1];fclose($s);
    $null=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $p=proc_open([PHP_BINARY,'-S',"127.0.0.1:$port",'-t','public'],[1=>['file',$null,'w'],2=>['file',$null,'w']],$pipes,BASE_PATH,array_replace(getenv(),$env));
    try{for($i=0;$i<60;$i++){if($socket=@fsockopen('127.0.0.1',$port,$a,$b,.1)){fclose($socket);break;}usleep(100000);} $fn("http://127.0.0.1:$port");}
    finally{proc_terminate($p);proc_close($p);}
}
$admin=login('admin@ritm.test');$client=login('client@ritm.test');$trainer=login('trainer@ritm.test');$expired=login('expired@ritm.test');
check('Клиент без токена 401',call('GET','/api/schedule')[0]===401);
$card=call('GET','/api/classes/2',$client);
check('Свободное место и активный абонемент',$card[1]['freeSeats']===1&&call('GET','/api/memberships/me',$client)[0]===200);
check('Просроченный абонемент запрещён',call('POST','/api/classes/2/book',$expired)[0]===403);
$booking=call('POST','/api/classes/2/book',$client);
check('Запись клиента 200',$booking[0]===200&&$booking[1]['class']['freeSeats']===0);
check('Повторная запись запрещена',call('POST','/api/classes/2/book',$client)[0]===409);
check('Тренер видит клиента',count(call('GET','/api/trainer/classes/2/participants',$trainer)[1])===2);
check('Отмена освобождает место',call('DELETE','/api/classes/2/book',$client)[1]['class']['freeSeats']===1);
$body=['title'=>'Интеграционная тренировка','type'=>'group','trainerId'=>2,'date'=>date('Y-m-d',strtotime('+3 days')),'startTime'=>'08:00','endTime'=>'09:00','room'=>'Зал 1','capacity'=>8,'status'=>'active','description'=>'Учебная проверка'];
$created=call('POST','/api/classes',$admin,$body);check('Администратор создал занятие 201',$created[0]===201);$id=$created[1]['id'];
$updated=call('PATCH','/api/classes/'.$id,$admin,['status'=>'done']);
check('Обновление и X-Job-Id',$updated[0]===200&&isset($updated[2]['x-job-id']));
check('Задача ожидает воркер',Queue::stats()['waiting']===1);
worker();check('Уведомление тренеру доставлено',str_contains(call('GET','/api/notifications',$trainer)[3],'Интеграционная тренировка'));
$rid=$updated[2]['x-request-id'];
$events=call('GET','/api/events?request_id='.$rid,$admin);check('Журнал коррелирует X-Request-Id',$events[0]===200&&$events[1][0]['entity_id']===$id&&$events[1][0]['user_id']===1);
if(!isset($options['skip-search'])) {
    worker('search');
    $found=call('GET','/api/search?q='.rawurlencode('Интеграционная'),$admin);
    check('OpenSearch видит новое занятие',$found[2]['x-search-engine']==='opensearch'&&in_array($id,array_column($found[1]['results'],'id'),true));
}
if(!isset($options['skip-analytics'])){
    worker('analytics');
    check('ClickHouse получил коррелированное событие',ClickHouse::query('SELECT count() AS n FROM events WHERE request_id={rid:String}',['rid'=>$rid])[0]['n']>=1);
    check('Агрегат ClickHouse по типу',ClickHouse::query("SELECT count() AS n FROM events WHERE type='class_updated'")[0]['n']>=1);
}
$r=call('POST','/api/classes/'.$id.'/ai/summary',$admin);
check('AI резюме созданного занятия',$r[0]===200&&str_contains($r[1]['summary'],'Интеграционная'));
$r=call('POST','/api/trainers/2/ai/summary',$admin);
check('AI фоновая задача 202',$r[0]===202&&$r[1]['status']==='queued');worker();
check('AI расписание done',call('GET',$r[2]['location'],$admin)[1]['status']==='done');
$r=call('POST','/api/reports',$admin);
check('Заказ отчёта 202',$r[0]===202);worker('reports');
check('Отчёт готов',call('GET',$r[2]['location'],$admin)[1]['status']==='done');
check('CSV отчет скачивается',call('GET',$r[2]['location'].'/download',$admin)[0]===200);
check('X-DB-Queries auth=1',(int)call('GET','/api/auth/me',$admin)[2]['x-db-queries']===1);
check('X-Response-Time присутствует',isset(call('GET','/api/auth/me',$admin)[2]['x-response-time']));
withServer(['REDIS_PORT'=>'1'],function($url)use($id){
    $a=login('admin@ritm.test',$url);
    $r=call('GET','/api/classes?limit=2',$a,null,$url);check('Redis down: чтение BYPASS',$r[0]===200&&$r[2]['x-cache']==='BYPASS');
    $r=call('PATCH','/api/classes/'.$id,$a,['status'=>'active'],$url);check('Redis down: изменение без Job-Id',$r[0]===200&&!isset($r[2]['x-job-id']));
    check('Redis down: отчёт 503',call('POST','/api/reports',$a,null,$url)[0]===503);
});
if(!isset($options['skip-search']))withServer(['OPENSEARCH_PORT'=>'1','OPENSEARCH_URL'=>'http://127.0.0.1:1'],function($url)use($admin){
    $r=call('GET','/api/search?q='.rawurlencode('йога'),$admin,null,$url);
    check('OpenSearch down: fallback PostgreSQL',$r[0]===200&&$r[2]['x-search-engine']==='postgres'&&$r[1]['total']>0);
});
if(!isset($options['skip-analytics'])) {
    withServer(['CLICKHOUSE_PORT'=>'1','CLICKHOUSE_URL'=>'http://127.0.0.1:1'],function($url){login('admin@ritm.test',$url);});
    check('ClickHouse down: событие осталось в PostgreSQL',Pg::one('SELECT count(*) n FROM events')['n']>ClickHouse::query('SELECT count() n FROM events')[0]['n']);
    EventsExportJob::exportAll();
    check('ClickHouse catch-up без дублей',Pg::one('SELECT count(*) n FROM events')['n']===ClickHouse::query('SELECT uniqExact(id) n FROM events')[0]['n']);
}
withServer(['DB_PORT'=>'1'],function($url)use($admin){check('PostgreSQL down: 503',call('GET','/api/auth/me',$admin,null,$url)[0]===503);});
$before=Pg::one('SELECT title FROM classes WHERE id=?',[$id]);
check('init-db повторно: сохранение данных',str_contains(script(['bin/init-db.php']),'данные не тронуты')&&Pg::one('SELECT title FROM classes WHERE id=?',[$id])===$before);
check('Постраничный вывод',count(call('GET','/api/trainers/2/classes?limit=1',$admin)[1])===1);
check('AI права тренера',call('POST','/api/classes/1/ai/summary',$trainer)[0]===403);
echo "Итого: $passed прошло, 0 не прошло\n";
