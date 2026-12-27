<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php'; require APP_PATH.'/helpers.php';
use App\Core\{Pg,Queue,Search,ClickHouse};
use App\Ai\AiService;
$options=getopt('',['url:','strict']);$base=$options['url']??'http://127.0.0.1:8000';$strict=isset($options['strict']);
$failed=0;$success=0;$skipped=0;
function check(string $name,callable $test,bool $optional=false): void {
    global $failed,$success,$skipped,$strict;
    try { $value=$test(); if($value===false)throw new RuntimeException('Проверка не прошла'); ++$success;echo "OK $name: $value\n"; }
    catch(Throwable $e){if($optional&&!$strict){++$skipped;echo "SKIP $name: ".$e->getMessage()."\n";}else{++$failed;echo "FAIL $name: ".$e->getMessage()."\n";}}
}
function request(string $path,?string $token=null,?array $data=null): array {
    global $base;$headers=['Content-Type: application/json'];if($token)$headers[]='Authorization: Bearer '.$token;
    $ctx=stream_context_create(['http'=>['method'=>$data===null?'GET':'POST','header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>10,'content'=>$data===null?'':json_encode($data)]]);
    $body=@file_get_contents($base.$path,false,$ctx);
    if($body===false)throw new RuntimeException('Не отвечает сервер PHP. Проверьте URL.');
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);
    $h=[];foreach($http_response_header as $line)if(str_contains($line,': ')){[$k,$v]=explode(': ',$line,2);$h[strtolower($k)]=$v;}
    return [(int)$m[1],json_decode($body,true),$h];
}
check('PostgreSQL',function(){
    $tables=['trainers','clients','client_profiles','classes','schedule','memberships','bookings','tags','class_tags','users','auth_tokens','notifications','report_requests','events','ai_jobs'];
    foreach($tables as $table)if(!Pg::one('SELECT to_regclass(?) AS tab',[$table])['tab'])throw new RuntimeException("Нет таблицы $table. Выполните init-db.php");
    return count($tables).' таблиц';
});
check('Redis',fn()=>Queue::redis()->ping()?'PING/PONG':false);
check('Очередь и воркер',function(){
    $job=Queue::push('demo',['seconds'=>0],'smoke');
    $p=proc_open([PHP_BINARY,'bin/worker.php','--queue=smoke','--until-empty'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,BASE_PATH);
    $log=stream_get_contents($pipes[1]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($p)!==0||!str_contains($log,$job)||Queue::stats('smoke')['waiting']!==0)throw new RuntimeException('Проверьте очередь и воркер');
    return 'пробная задача выполнена';
});
$token=null;
check('REST API и вход',function()use(&$token){
    if(request('/api/auth/me')[0]!==401)throw new RuntimeException('Ожидался 401');
    $r=request('/api/auth/login',null,['email'=>'admin@ritm.test','password'=>'123456']);
    $token=$r[1]['token']??null;
    if($r[0]!==200||!$token||request('/api/auth/me',$token)[0]!==200)throw new RuntimeException('Вход не работает');
    return '401 без токена, 200 после входа';
});
check('Кеш',function()use(&$token){
    if(!$token)throw new RuntimeException('Нет входа');
    request('/api/classes?limit=2',$token);$r=request('/api/classes?limit=2',$token);
    return ($r[2]['x-cache']??'')==='HIT'?'повторный запрос HIT':false;
});
check('Журнал',fn()=>Pg::one("SELECT count(*) AS n FROM events WHERE type='login'")['n']>0?'события входа записаны':false);
check('OpenSearch',function(){if(!Search::ping())throw new RuntimeException('Запустите OpenSearch и reindex.php');$r=Search::search('йога');return $r['total']>0?'поиск вернул занятия':false;},true);
check('ClickHouse',function(){if(!ClickHouse::enabled())throw new RuntimeException('ClickHouse отключён');return ClickHouse::query('SELECT count() AS n FROM events')[0]['n']>=0?'таблица events доступна':false;},true);
check('Grafana',function(){
    $url=getenv('GRAFANA_URL')?:'http://127.0.0.1:'.(getenv('GRAFANA_PORT')?:3000);
    $ctx=stream_context_create(['http'=>['timeout'=>5]]);
    $data=json_decode(@file_get_contents($url.'/api/dashboards/uid/events-overview',false,$ctx)?:'',true);
    return count($data['dashboard']['panels']??[])>=4?'панель аналитики доступна':false;
},true);
check('AI',function()use(&$token){
    if(!$token)throw new RuntimeException('Нет входа');
    $r=request('/api/classes/1/ai/summary',$token,[]);
    return $r[0]===200&&strlen($r[1]['summary']??'')>0?'резюме получено ('.($r[1]['model']??'').')':false;
});
echo "Итого: $success OK, $failed FAIL, $skipped SKIP\n";exit($failed?1:0);
