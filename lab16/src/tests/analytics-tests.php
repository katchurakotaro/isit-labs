<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\{Pg, Events};

$base = $argv[1] ?? 'http://127.0.0.1:8000';
$passed = 0;
function check(string $name,bool $ok): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL '.$name);
    echo 'PASS '.$name.PHP_EOL;
    $passed++;
}
function call(string $method,string $path,?string $token=null,?array $data=null,array $extra=[]): array {
    global $base;
    $headers = ['Content-Type: application/json', ...$extra];
    if ($token !== null) $headers[]='Authorization: Bearer '.$token;
    $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),
        'content'=>$data === null ? '' : json_encode($data,JSON_THROW_ON_ERROR),'ignore_errors'=>true,'timeout'=>15]]);
    $raw=file_get_contents($base.$path,false,$ctx);
    if ($raw === false) throw new RuntimeException('HTTP недоступен');
    preg_match('/\s(\d{3})\s/',$http_response_header[0],$m);
    $h=[];
    foreach ($http_response_header as $line) if (str_contains($line,': ')) {
        [$k,$v]=explode(': ',$line,2);$h[strtolower($k)]=$v;
    }
    return [(int)$m[1],json_decode($raw,true),$h,$raw];
}

use App\Core\{ClickHouse, Queue};
use App\Jobs\EventsExportJob;
function scalar(string $sql): int { return (int)Pg::db()->query($sql)->fetchColumn(); }
function chcount(): int {return (int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n'];}
function worker(): void {
    $code=0;passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/worker.php').' --queue=analytics --until-empty',$code);
    check('Воркер выгрузки завершился успешно',$code===0);
}
function normalized(array $rows): array {
    return array_map(fn($row)=>array_map(fn($v)=>is_numeric($v)? (float)$v:$v,$row),$rows);
}
try {
    if (($argv[2]??'live')==='live') {
        check('ClickHouse отвечает',ClickHouse::ping());
        check('Параметризованный запрос',ClickHouse::query('SELECT {id:UInt32}+1 AS n',['id'=>5])[0]['n']===6);
        try {ClickHouse::query('SELECT * FROM missing_table_lab14');check('Ошибка SQL',false);}
        catch (RuntimeException $e) {check('Ошибка SQL возвращена клиенту',$e->getCode()===502);}
        $login=call('POST','/api/auth/login',null,['email'=>'admin@ritm.test','password'=>'123456']);
        check('Успешный вход',$login[0]===200);$token=$login[1]['token'];
        $bad=call('POST','/api/auth/login',null,['email'=>'admin@ritm.test','password'=>'wrong']);
        check('Неудачный вход',$bad[0]===401);
        $search=call('GET','/api/search?q='.rawurlencode('Пилатес'),$token,null,['X-Search-Mode: postgres']);
        check('Поиск через резерв PostgreSQL в тестовом режиме',$search[0]===200 && $search[1]['engine']==='postgres');
        check('Три события в PostgreSQL, ClickHouse ещё пуст',scalar('SELECT count(*) FROM events')===3 && chcount()===0);
        check('Склейка трёх событий в одну задачу',Queue::stats('analytics')['waiting']===1);
        echo 'PostgreSQL: '.scalar('SELECT count(*) FROM events').'; ClickHouse: '.chcount().'; очередь analytics: '.Queue::stats('analytics')['waiting'].PHP_EOL;
        worker();
        check('Все три живых события перенесены',chcount()===3);
        $rid=$login[2]['x-request-id'];
        $row=ClickHouse::query('SELECT user_id,user_role,user_name,type FROM events WHERE request_id={rid:String}',['rid'=>$rid])[0];
        check('Корреляция запроса и денормализация',$row['user_id']===1 && $row['user_role']==='admin' && $row['type']==='login');
        check('Повторный запуск не дублирует',EventsExportJob::exportAll()===0 && chcount()===3);
        check('Проверка уникальности id',ClickHouse::query('SELECT uniqExact(id) AS n FROM events')[0]['n']===chcount());
    } else {
        check('Число событий в обеих базах одинаково',scalar('SELECT count(*) FROM events')===chcount());
        check('Повторный экспорт без дублей',EventsExportJob::exportAll()===0 && ClickHouse::query('SELECT uniqExact(id) AS n FROM events')[0]['n']===chcount());
        $text=file_get_contents(BASE_PATH.'/sql/clickhouse-analytics.sql');
        $queries=[];$key=null;
        foreach(explode("\n",$text) as $line){
            if(preg_match('/^-- @query (\d+)\./',$line,$m)){ $key=(int)$m[1];$queries[$key]='';}
            elseif($key!==null && !str_starts_with(trim($line),'--'))$queries[$key].=$line."\n";
        }
        $day="(occurred_at AT TIME ZONE 'UTC')::date";$today="(now() AT TIME ZONE 'UTC')::date";
        $pg=[
          "SELECT $day AS day,count(*) AS total,count(*) FILTER(WHERE type='server_error') AS errors,round(100.0*count(*) FILTER(WHERE type='server_error')/count(*),2) AS error_percent FROM events WHERE $day >= $today-6 GROUP BY day ORDER BY day",
          'SELECT type,count(*) AS total FROM events GROUP BY type ORDER BY total DESC,type',
          "SELECT $day AS day,count(*) AS total FROM events WHERE $day >= $today-13 GROUP BY day ORDER BY day",
          'SELECT u.name,u.role,count(*) AS actions FROM events e JOIN users u ON e.user_id=u.id GROUP BY u.id,u.name,u.role ORDER BY actions DESC LIMIT 5',
          "SELECT category,count(*) AS total,round(100.0*count(*)/sum(count(*)) OVER(),1) AS percent FROM events WHERE $day >= $today-6 GROUP BY category ORDER BY total DESC",
          "SELECT EXTRACT(HOUR FROM occurred_at AT TIME ZONE 'UTC')::int AS hour,count(*) AS total FROM events GROUP BY hour ORDER BY hour",
          "SELECT details->>'query' AS query,count(*) AS searches,round(avg((details->>'took_ms')::numeric),1) AS avg_ms,count(*) FILTER(WHERE (details->>'found')::int=0) AS not_found FROM events WHERE type='search' GROUP BY query ORDER BY searches DESC,query LIMIT 10",
        ];
        foreach($pg as $i=>$sql){
            $left=normalized(Pg::db()->query($sql)->fetchAll());
            $right=normalized(ClickHouse::query($queries[$i]));
            // Float ties are rounded differently across engines; allow at most 0.1 for rounded percentage/time.
            foreach($left as $j=>$row) foreach($row as $k=>$v) {
                if(in_array($k,['percent','error_percent','avg_ms'],true) && isset($right[$j][$k]) && abs($v-$right[$j][$k])<=0.10001) $left[$j][$k]=$right[$j][$k];
            }
            check("Запрос $i совпадает с PostgreSQL",$left===$right);
        }
        $pgDays=normalized(Pg::db()->query("SELECT $day AS day,count(*) AS total FROM events GROUP BY day ORDER BY day")->fetchAll());
        $chDays=normalized(ClickHouse::query('SELECT toDate(occurred_at) AS day,count() AS total FROM events GROUP BY day ORDER BY day'));
        check('Проверка копии по всем дням',$pgDays===$chDays);
    }
    echo "\nИтого: $passed прошло, 0 не прошло\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
