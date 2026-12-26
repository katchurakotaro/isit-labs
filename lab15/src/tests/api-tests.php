<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Pg;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/');
$passed = 0;
$failed = 0;

function call(string $method, string $path, ?string $token = null, ?array $body = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($token !== null) $headers[] = 'Authorization: Bearer ' . $token;
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    $options = ['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>5,'follow_location'=>0];
    if ($body !== null) $options['content'] = json_encode($body, JSON_THROW_ON_ERROR);
    $payload = @file_get_contents($base . $path, false, stream_context_create(['http'=>$options]));
    if ($payload === false) throw new RuntimeException('Сервер тестирования недоступен');
    preg_match('/^HTTP\/\S+\s+(\d+)/', $http_response_header[0], $parts);
    return [(int)$parts[1], $payload === '' ? null : json_decode($payload,true,512,JSON_THROW_ON_ERROR),$http_response_header];
}

function check(string $name, bool $ok): void
{
    global $passed,$failed;
    if ($ok) $passed++; else $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
}

function expectCode(string $name,int $code,array $response): array
{
    check($name . " → $code", $response[0] === $code);
    return $response;
}

function login(string $email): string
{
    [, $json] = expectCode('Вход '.$email,200,call('POST','/api/auth/login',null,['email'=>$email,'password'=>'123456']));
    if (!isset($json['token'])) throw new RuntimeException('Невозможно продолжить без тестового токена');
    check('Профиль без хеша', isset($json['user']['role']) && !isset($json['user']['password_hash']));
    return $json['token'];
}

try {
    expectCode('Список без токена',401,call('GET','/api/classes'));
    expectCode('Неизвестный маршрут без токена',401,call('GET','/api/missing'));
    expectCode('Подменённый токен',401,call('GET','/api/classes','bad'));
    expectCode('Неверный пароль',401,call('POST','/api/auth/login',null,['email'=>'admin@ritm.test','password'=>'wrong']));
    $admin = login('admin@ritm.test');
    $trainer = login('trainer@ritm.test');
    $client = login('client@ritm.test');
    $expired = login('expired@ritm.test');
    $me = expectCode('Профиль администратора',200,call('GET','/api/auth/me',$admin))[1];
    check('Роль admin подтверждена сервером', ($me['user']['role'] ?? null) === 'admin');
    check('Хеши паролей в PostgreSQL', Pg::one("SELECT count(*) AS n FROM users WHERE password_hash NOT LIKE '$%'")['n'] === 0);
    check('Токен хранится в PostgreSQL только в виде SHA-256',
        Pg::one('SELECT token_hash FROM auth_tokens WHERE token_hash=?',[hash('sha256',$admin)])['token_hash'] !== $admin);
    $search = expectCode('Поиск с кириллическим регистром',200,call('GET','/api/classes?q='.rawurlencode('пИЛаТ'),$admin))[1];
    check('Поиск возвращает пилатес', count($search)===1 && $search[0]['id']===3);
    $text = expectCode('SQL-подобный текст поиска',200,call('GET','/api/classes?q='.rawurlencode("' OR 1=1 --"),$admin))[1];
    check('Строка поиска обработана как литерал', $text===[]);
    $own = expectCode('Расписание тренера',200,call('GET','/api/trainer/classes',$trainer))[1];
    check('Тренер видит только назначенные занятия', count($own)===2 && count(array_filter($own,fn($r)=>$r['trainerId']!==2))===0);
    expectCode('Участники своего занятия',200,call('GET','/api/trainer/classes/2/participants',$trainer));
    expectCode('Участники чужого занятия',403,call('GET','/api/trainer/classes/3/participants',$trainer));
    expectCode('Данные клиентов для тренера',403,call('GET','/api/clients',$trainer));
    $date = (new DateTimeImmutable('today',new DateTimeZone('Europe/Moscow')))->modify('+13 days')->format('Y-m-d');
    $data = ['title'=>'Тестовое занятие','trainerId'=>1,'type'=>'group','capacity'=>8,'description'=>'Занятие автотеста',
        'date'=>$date,'startTime'=>'08:00','endTime'=>'09:00','room'=>'Зал 1','status'=>'active'];
    expectCode('Создание от тренера',403,call('POST','/api/classes',$trainer,$data));
    expectCode('Удаление от тренера',403,call('DELETE','/api/classes/1',$trainer));
    $error = expectCode('Некорректное время',422,call('POST','/api/classes',$admin,array_replace($data,['endTime'=>'07:00'])))[1];
    check('Сервер вернул errors.endTime', isset($error['errors']['endTime']));
    $created = expectCode('Создание занятия',201,call('POST','/api/classes',$admin,$data));
    $id = $created[1]['id'];
    check('Location указывает на созданное занятие', in_array('Location: /api/classes/'.$id,$created[2],true));
    $path = '/api/classes/'.$id;
    expectCode('Карточка созданного занятия',200,call('GET',$path,$admin));
    $item = expectCode('Полное обновление',200,call('PUT',$path,$admin,array_replace($data,['capacity'=>9])))[1];
    check('Изменение вместимости сохранено', $item['capacity']===9);
    $item = expectCode('Частичная отметка проведено',200,call('PATCH',$path,$admin,['status'=>'done']))[1];
    check('PATCH сохраняет остальные поля', $item['capacity']===9 && $item['status']==='done');
    $removed = expectCode('Удаление занятия',204,call('DELETE',$path,$admin));
    check('204 без JSON-тела', $removed[1]===null);
    expectCode('Чтение удалённой записи',404,call('GET',$path,$admin));
    expectCode('Удаление тренера с сохранёнными связями',409,call('DELETE','/api/trainers/2',$admin));
    expectCode('Повтор email клиента',409,call('POST','/api/clients',$admin,['name'=>'Проверочный клиент','email'=>'ALEX@example.test','phone'=>'+7 900 300 10 20']));
    expectCode('Абонемент своего клиента',200,call('GET','/api/memberships/me',$client));
    expectCode('Абонемент истёк',403,call('POST','/api/classes/2/book',$expired));
    expectCode('Заполненное занятие',409,call('POST','/api/classes/4/book',$client));
    $book = expectCode('Запись на последнее место',200,call('POST','/api/classes/2/book',$client))[1];
    check('Мест больше нет', $book['class']['freeSeats']===0);
    expectCode('Повторная запись',409,call('POST','/api/classes/2/book',$client));
    expectCode('Чужая отмена',404,call('DELETE','/api/classes/2/book',$expired));
    $cancel = expectCode('Отмена своей записи',200,call('DELETE','/api/classes/2/book',$client))[1];
    check('Место освободилось', $cancel['class']['freeSeats']===1);
    Pg::query("UPDATE auth_tokens SET expires_at=now()-interval '1 minute' WHERE token_hash=?", [hash('sha256',$expired)]);
    expectCode('Истёкший токен',401,call('GET','/api/auth/me',$expired));
    expectCode('Выход отозвал токен',204,call('POST','/api/auth/logout',$admin));
    expectCode('Повтор запроса с отозванным токеном',401,call('GET','/api/classes',$admin));
    expectCode('Выход тренера',204,call('POST','/api/auth/logout',$trainer));
    expectCode('Выход клиента',204,call('POST','/api/auth/logout',$client));
} catch (Throwable $error) {
    check('Сбой прогона: ' . $error->getMessage(), false);
}
echo PHP_EOL . "Итого: $passed прошло, $failed не прошло" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
