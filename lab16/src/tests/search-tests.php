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
function call(string $method,string $path,?string $token=null,?array $data=null): array {
    global $base;
    $headers = ['Content-Type: application/json'];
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

function loginSearch(string $role): string {
    $r=call('POST','/api/auth/login',null,['email'=>$role.'@ritm.test','password'=>'123456']);
    if ($r[0]!==200) throw new RuntimeException('Вход не выполнен');
    return $r[1]['token'];
}
function findSearch(string $q,string $token,string $extra=''): array {
    return call('GET','/api/search?q='.rawurlencode($q).$extra,$token);
}
function includes(array $r,int $id): bool {
    return $r[0]===200 && in_array($id,array_column($r[1]['results'],'id'),true);
}
function worker(): void {
    $code=0;passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/worker.php').' --queue=search --until-empty',$code);
    check('Воркер завершился успешно',$code===0);
}
try {
    $token=loginSearch('admin');$trainer=loginSearch('trainer');
    check('Без токена 401',call('GET','/api/search?q=x')[0]===401);
    check('OpenSearch доступен',App\Core\Search::ping());
    $count=App\Core\Search::checked('GET','/'.App\Core\Search::alias().'/_count');
    check('Шесть стартовых документов',$count['count']===6);
    $a=App\Core\Search::reindexAll();
    check('Атомарная смена алиаса и удаление прежнего индекса',count($a['removed'])===1 && $a['count']===6);
    $mapping=App\Core\Search::checked('GET','/'.App\Core\Search::alias().'/_mapping');
    $fields=reset($mapping)['mappings']['properties'];
    check('Правильный mapping',$fields['title']['analyzer']==='russian' && $fields['status']['type']==='keyword');
    $an=App\Core\Search::checked('POST','/'.App\Core\Search::alias().'/_analyze',['analyzer'=>'russian','text'=>'тренировка тренировки']);
    check('Словоформы сводятся к основе',$an['tokens'][0]['token']===$an['tokens'][1]['token']);
    try {
        App\Core\Search::bulk([['id'=>999999,'date'=>'bad-date']],App\Core\Search::alias());
        check('Ошибки bulk не скрываются',false);
    } catch (RuntimeException $e) { check('Ошибки bulk не скрываются',$e->getCode()===502); }
    foreach (['тренировки'=>2,'тренеровка'=>4,'спина здоровая'=>5,'Смирнова'=>1,'корпуса'=>3] as $q=>$id) {
        $r=findSearch($q,$token);check("Поиск '$q'",includes($r,$id) && $r[2]['x-search-engine']==='opensearch');
        echo "QUERY $q -> {$r[1]['total']}; first: ".($r[1]['results'][0]['title']??'').PHP_EOL;
    }
    $r=findSearch('несуществующееслово',$token);
    check('Пустой результат 200 и сообщение',$r[0]===200 && $r[1]['total']===0 && $r[1]['message']!==null);
    check('Пустой запрос 422',findSearch('  ',$token)[0]===422);
    foreach (['&limit=0','&status=wrong','&offset=-1','&trainerId=x'] as $q) check('422 '.$q,findSearch('тренировка',$token,$q)[0]===422);
    $f=findSearch('тренировки',$token,'&status=active&trainerId=2&limit=1');
    check('Фильтр и пагинация',$f[1]['total']>=2 && count($f[1]['results'])===1 && $f[1]['results'][0]['trainer_id']===2);
    $g=findSearch('тренировки',$token,'&status=active&trainerId=2&limit=1&offset=1');
    check('Следующая страница',$g[1]['results'][0]['id']!==$f[1]['results'][0]['id']);
    check('Тренер видит только назначенные занятия',!includes(findSearch('йога',$trainer),1));
    check('Подмена тренера 403',findSearch('йога',$trainer,'&trainerId=1')[0]===403);
    $date=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->modify('+15 days')->format('Y-m-d');
    $body=['title'=>'<script>alert(1)</script> Агатовый баланс','trainerId'=>1,'type'=>'group','capacity'=>8,'description'=>'Тест поиска',
        'date'=>$date,'startTime'=>'08:00','endTime'=>'09:00','room'=>'Зал 1','status'=>'active'];
    $created=call('POST','/api/classes',$token,$body);check('POST возвращает 201',$created[0]===201);$id=$created[1]['id'];
    check('Отставание до воркера',!includes(findSearch('агатовый',$token),$id));
    worker();
    $r=findSearch('агатовый',$token);
    check('После воркера документ найден',includes($r,$id));
    $highlight=$r[1]['results'][0]['highlight']['title'];
    check('Подсветка экранирует script',str_contains($highlight,'<mark>') && str_contains($highlight,'&lt;script&gt;') && !str_contains($highlight,'<script>'));
    echo "HIGHLIGHT ".$highlight.PHP_EOL;
    $updated=call('PATCH','/api/classes/'.$id,$token,['title'=>'Малахитовый баланс']);
    check('PATCH 200',$updated[0]===200);
    check('Старый индекс до воркера',includes(findSearch('агатовый',$token),$id) && !includes(findSearch('малахитовый',$token),$id));
    worker();
    check('Индекс догнал PostgreSQL',includes(findSearch('малахитовый',$token),$id) && !includes(findSearch('агатовый',$token),$id));
    App\Core\Queue::push('search_index',['class_id'=>$id],'search');worker();
    check('Повтор не создаёт дубликат',App\Core\Search::checked('GET','/'.App\Core\Search::alias().'/_count')['count']===7);
    $renamed=call('PATCH','/api/trainers/1',$token,['name'=>'Тренер Изумрудова']);
    check('Переименование тренера',$renamed[0]===200);worker();
    check('Имя тренера синхронизировано',includes(findSearch('Изумрудова',$token),1) && includes(findSearch('Изумрудова',$token),$id));
    call('PATCH','/api/trainers/1',$token,['name'=>'Анна Смирнова']);worker();
    check('DELETE 204',call('DELETE','/api/classes/'.$id,$token)[0]===204);worker();
    check('Документ удалён',!includes(findSearch('малахитовый',$token),$id));
    $event=Pg::one("SELECT details FROM events WHERE type='search' ORDER BY id DESC LIMIT 1");
    check('Журнал содержит запрос, число и время',isset(json_decode($event['details'],true)['found'],json_decode($event['details'],true)['took_ms']));
    $analytics=Pg::db()->query(file_get_contents(BASE_PATH.'/sql/search-analytics.sql'))->fetchAll();
    check('Популярные и пустые запросы',count($analytics)>1 && array_sum(array_column($analytics,'without_results'))>0);
    echo "\nИтого: $passed прошло, 0 не прошло\n";
} catch (Throwable $e) {fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
