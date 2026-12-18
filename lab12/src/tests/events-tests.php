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
function event(array $response,string $type): array {
    $id=$response[2]['x-request-id'] ?? '';
    check("$type: X-Request-Id",preg_match('/^[a-f0-9]{16}$/',$id)===1);
    $row=Pg::one('SELECT * FROM events WHERE request_id=? AND type=?',[$id,$type]);
    check("$type: запись связана с HTTP",$row!==null);
    return $row;
}
function noEvent(array $response,string $type): bool {
    return !Pg::one('SELECT 1 FROM events WHERE request_id=? AND type=?',[$response[2]['x-request-id'],$type]);
}
function login(string $role,string $pass='123456'): array {
    return call('POST','/api/auth/login',null,['email'=>$role.'@ritm.test','password'=>$pass]);
}
try {
    $admin=login('admin'); check('Вход администратора',$admin[0]===200);
    $token=$admin[1]['token']; $aid=$admin[1]['user']['id'];
    check('Вход содержит участника',event($admin,'login')['user_id']===$aid);
    $bad=login('admin','synthetic-wrong-password');
    $row=event($bad,'login_failed');
    check('Неверный пароль: 401, причина, известный пользователь',$bad[0]===401 && $row['user_id']===$aid && json_decode($row['details'],true)['reason']==='wrong_password');
    $unknown=login('notfound');
    check('Неизвестный email: участник NULL',event($unknown,'login_failed')['user_id']===null);
    $trainer=login('trainer')[1]['token'];
    $client=login('client')[1]['token'];
    check('Журнал доступен только администратору',call('GET','/api/events',$trainer)[0]===403 && call('GET','/api/events',$client)[0]===403 && call('GET','/api/events')[0]===401);
    $date=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->modify('+14 days')->format('Y-m-d');
    $body=['title'=>'Проверка журнала','trainerId'=>1,'type'=>'group','capacity'=>8,'description'=>'Автотест','date'=>$date,'startTime'=>'08:00','endTime'=>'09:00','room'=>'Зал 1','status'=>'active'];
    $created=call('POST','/api/classes',$token,$body);
    check('Создание занятия 201',$created[0]===201);
    $id=$created[1]['id'];
    check('Создание: ID',event($created,'class_created')['entity_id']===$id);
    $updated=call('PATCH','/api/classes/'.$id,$token,['capacity'=>9]);
    check('Изменение: поля',in_array('capacity',json_decode(event($updated,'class_updated')['details'],true)['changed'],true));
    $deleted=call('DELETE','/api/classes/'.$id,$token);
    check('Удаление: ID',event($deleted,'class_deleted')['entity_id']===$id);
    $again=call('DELETE','/api/classes/'.$id,$token);
    check('404 не пишет удаление',$again[0]===404 && noEvent($again,'class_deleted'));
    $invalid=call('POST','/api/classes',$token,array_replace($body,['endTime'=>'07:00']));
    check('422 не пишет создание',$invalid[0]===422 && noEvent($invalid,'class_created'));
    $person=call('POST','/api/trainers',$token,['name'=>'Тестовый тренер','specialty'=>'Тест']);
    check('Создание тренера',$person[0]===201); $pid=$person[1]['id'];
    check('Тренер: запись',event($person,'trainer_created')['entity_id']===$pid);
    event(call('PATCH','/api/trainers/'.$pid,$token,['name'=>'Новый тренер']),'trainer_updated');
    event(call('DELETE','/api/trainers/'.$pid,$token),'trainer_deleted');
    $book=call('POST','/api/classes/2/book',$client);
    check('Запись клиента',$book[0]===200);event($book,'booking_created');
    $cancel=call('DELETE','/api/classes/2/book',$client);
    check('Отмена записи',$cancel[0]===200); event($cancel,'booking_cancelled');
    $error=call('GET','/api/debug/error',$token);
    check('Учебная ошибка 500',$error[0]===500);
    $err=event($error,'server_error');
    check('Ошибка содержит метод, путь и код',json_decode($err['details'],true)['code']===500);
    $rq=$updated[2]['x-request-id'];
    $found=call('GET','/api/events?type=class_updated&user_id='.$aid.'&request_id='.$rq.'&limit=1',$token);
    check('Комбинированные фильтры, count и корреляция',$found[0]===200 && $found[2]['x-total-count']==='1' && $found[1][0]['request_id']===$rq);
    echo "\nGET /api/events?type=class_updated&user_id=$aid&request_id=$rq&limit=1\nHTTP {$found[0]}; X-Total-Count: {$found[2]['x-total-count']}\n";
    echo json_encode($found[1],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n\n";
    $today=(new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    $first=call('GET','/api/events?from='.$today.'&to='.$today.'&sort=time&limit=1',$token);
    $next=call('GET','/api/events?from='.$today.'&to='.$today.'&sort=time&limit=1&offset=1',$token);
    check('Дата включительно и страницы',$first[0]===200 && $first[2]['x-total-count']===$next[2]['x-total-count'] && $first[1][0]['id']<$next[1][0]['id']);
    $last=call('GET','/api/events?sort=-time&limit=1',$token);
    check('Сортировка по убыванию',$last[1][0]['id']>$first[1][0]['id']);
    foreach (['type=invalid','type%5B%5D=login','sort=bad','limit=0','offset=-1','from=2026-02-30','from=2026-04-01&to=2026-03-01','user_id=1%20OR%201=1'] as $q)
        check('422 '.$q,call('GET','/api/events?'.$q,$token)[0]===422);
    $clean=Events::clean(['AuthOrization'=>'demo','nested'=>['PASSWORD'=>'demo','access_token'=>'demo','safe'=>1]]);
    check('Рекурсивная очистка и регистр',$clean===['nested'=>['safe'=>1]]);
    $leak=Pg::one("SELECT count(*) AS n FROM events WHERE details::text LIKE ? OR details::text LIKE ?",['%synthetic-wrong-password%','%'.$token.'%']);
    check('Пароль и токен отсутствуют в журнале',(int)$leak['n']===0);
    $report=call('POST','/api/reports',$token);
    check('Заказ отчёта 202',$report[0]===202);event($report,'report_requested');
    $code=0;passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(BASE_PATH.'/bin/worker.php').' --queue=reports --until-empty',$code);
    check('Воркер отчёта',$code===0);
    $download=call('GET',$report[2]['location'].'/download',$token);
    check('CSV загружен',$download[0]===200 && str_starts_with($download[3],"\xEF\xBB\xBF"));event($download,'report_downloaded');
    // Искусственный отказ журнала в отдельной учебной базе, восстановление таблицы в finally.
    Pg::db()->exec('ALTER TABLE events RENAME TO events_test_unavailable');
    try {
        check('Отказ журнала не ломает вход',login('trainer')[0]===200);
    } finally {
        Pg::db()->exec('ALTER TABLE events_test_unavailable RENAME TO events');
    }
    $logout=call('POST','/api/auth/logout',$token);
    check('Выход 204, автор сохранён',$logout[0]===204 && event($logout,'logout')['user_id']===$aid);
    echo "\nИтого: $passed прошло, 0 не прошло\n";
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage().PHP_EOL);
    exit(1);
}
