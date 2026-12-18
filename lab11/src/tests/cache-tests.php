<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\Cache;

$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000', '/');
$passed = $failed = 0;

function api(string $method, string $path, string $token = '', ?array $data = null, bool $bypass = false): array
{
    global $base;
    $headers = "Accept: application/json\r\nContent-Type: application/json";
    if ($token !== '') $headers .= "\r\nAuthorization: Bearer $token";
    if ($bypass) $headers .= "\r\nX-Cache-Mode: off";
    $options = ['method' => $method, 'header' => $headers, 'ignore_errors' => true, 'timeout' => 8];
    if ($data !== null) $options['content'] = json_encode($data, JSON_THROW_ON_ERROR);
    $body = file_get_contents($base . $path, false, stream_context_create(['http' => $options]));
    if ($body === false) throw new RuntimeException('Нет ответа от ' . $base);
    $header = implode("\n", $http_response_header);
    preg_match('/^HTTP\/\S+ (\d+)/', $header, $code);
    preg_match('/^X-Cache: (\w+)/mi', $header, $cache);
    return ['code' => (int) $code[1], 'cache' => $cache[1] ?? '', 'body' => $body === '' ? null : json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function check(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) $passed++; else $failed++;
    printf("%s %s\n", $condition ? 'PASS' : 'FAIL', $name);
}

function signIn(string $role): string
{
    $response = api('POST', '/api/auth/login', '', ['email' => "$role@ritm.test", 'password' => '123456']);
    return $response['body']['token'] ?? throw new RuntimeException("Не удалось войти как $role");
}

$redis = Cache::redis() ?? throw new RuntimeException('Тесту нужен Redis');
Cache::flushApp();
$admin = signIn('admin');
$trainer = signIn('trainer');
$client = signIn('client');
$expired = signIn('expired');
$get = fn(string $path) => api('GET', $path, $admin);
$list = '/api/classes?sort=-id&limit=2';
$directory = '/api/trainers';
$card = '/api/classes/2';

foreach ([$directory, $card, $list] as $path) {
    $miss = $get($path);
    $hit = $get($path);
    check("$path: MISS → HIT, данные совпадают",
        $miss['code'] === 200 && $miss['cache'] === 'MISS' && $hit['cache'] === 'HIT' && $miss['body'] === $hit['body']);
}
$ttl = $redis->ttl('trainers:all:v0');
check('TTL справочника в диапазоне 180–207 секунд с учётом времени запроса', $ttl >= 178 && $ttl <= 207);
Cache::set('test:expires', ['ok' => true], 1);
check('Ключ реально записан с TTL', Cache::get('test:expires') === ['ok' => true] && $redis->ttl('test:expires') === 1);
usleep(1200000);
check('Redis удаляет ключ по TTL', $redis->ttl('test:expires') === -2 && Cache::get('test:expires') === null);
$bypass = api('GET', $card, $admin, null, true);
check('Явный обход возвращает BYPASS, сохраняет тело и существующий HIT',
    $bypass['cache'] === 'BYPASS' && $bypass['body'] === $get($card)['body'] && $get($card)['cache'] === 'HIT');

$alternate = $get($list . '&page=2');
check('Страницы имеют разные ключи', $alternate['cache'] === 'MISS' && $alternate['body'] !== $get($list)['body']);
$filtered = $get($list . '&type=individual');
check('Фильтр создаёт свой ключ', $filtered['cache'] === 'MISS' && count($filtered['body']) === 1 && $filtered['body'][0]['type'] === 'individual');
$trainerList = api('GET', $list, $trainer);
check('Тренер получает свой список даже после прогрева общего', $trainerList['cache'] === 'MISS' &&
    count($trainerList['body']) === 2 && array_unique(array_column($trainerList['body'], 'trainerId')) === [2]);
check('Общий кеш карточки не открывает чужое занятие тренеру', api('GET', '/api/classes/1', $trainer)['code'] === 403);
check('Кеш не отменяет авторизацию', api('GET', $card)['code'] === 401);

$tomorrow = new DateTimeImmutable('+2 days', new DateTimeZone('Europe/Moscow'));
$payload = ['title'=>'Кеш: новая тренировка','type'=>'group','trainerId'=>1,'capacity'=>12,'description'=>'Для автотеста',
    'date'=>$tomorrow->format('Y-m-d'),'startTime'=>'08:00','endTime'=>'09:00','room'=>'Зал 3','status'=>'active'];
$new = api('POST', '/api/classes', $admin, $payload);
$id = $new['body']['id'] ?? throw new RuntimeException('POST занятия не вернул ID');
$created = $get($list);
check('POST инвалидирует прогретый список', $new['code'] === 201 && $created['cache'] === 'MISS' && $created['body'][0]['id'] === $id);
$newPath = "/api/classes/$id";
$get($newPath);
$patch = api('PATCH', $newPath, $admin, ['title' => 'Кеш: обновлённая тренировка']);
$updated = $get($newPath);
check('PATCH инвалидирует карточку', $patch['code'] === 200 && $updated['cache'] === 'MISS' && $updated['body']['title'] === 'Кеш: обновлённая тренировка');
$updatedList = $get($list);
check('PATCH инвалидирует список', $updatedList['cache'] === 'MISS' && $updatedList['body'][0]['title'] === $updated['body']['title']);
$deleted = api('DELETE', $newPath, $admin);
$afterDelete = $get($list);
check('DELETE удаляет карточку и инвалидирует список', $deleted['code'] === 204 && $get($newPath)['code'] === 404
    && $afterDelete['cache'] === 'MISS' && !in_array($id, array_column($afterDelete['body'], 'id'), true));

$oldTrainer = $get($directory)['body'][1];
$get($card);
$renamed = api('PATCH', '/api/trainers/2', $admin, ['name' => 'Илья Орлов (проверка кеша)']);
try {
    $newDirectory = $get($directory);
    $newCard = $get($card);
    check('Правка тренера инвалидирует справочник и карточки', $renamed['code'] === 200 &&
        $newDirectory['cache'] === 'MISS' && $newCard['cache'] === 'MISS' && $newCard['body']['trainer'] === 'Илья Орлов (проверка кеша)');
    check('Поиск видит новое имя тренера',
        count($get('/api/classes?limit=10&q=' . rawurlencode('проверка кеша'))['body']) === 2);
} finally {
    api('PATCH', '/api/trainers/2', $admin, ['name' => $oldTrainer['name']]);
}

$get($card);
api('GET', $card, $client);
check('Истёкший абонемент, нет мест и чужая отмена проверяются в БД',
    api('POST', $card . '/book', $expired)['code'] === 403
    && api('POST', '/api/classes/4/book', $client)['code'] === 409
    && api('DELETE', $card . '/book', $expired)['code'] === 404);
$booked = api('POST', $card . '/book', $client);
try {
    $viewer = $get($card);
    $mine = api('GET', $card, $client);
    $other = api('GET', $card, $expired);
    check('Запись инвалидирует карточку, обновляет места и изолирует myBooking',
        $booked['code'] === 200 && $viewer['cache'] === 'MISS' && $viewer['body']['freeSeats'] === 0
        && $viewer['body']['myBooking'] === null && isset($mine['body']['myBooking']['id']) && $other['body']['myBooking'] === null);
    check('Повторная запись отклоняется', api('POST', $card . '/book', $client)['code'] === 409);
} finally {
    $cancelled = api('DELETE', $card . '/book', $client);
}
$fresh = $get($card);
check('Отмена инвалидирует карточку и освобождает место',
    $cancelled['code'] === 200 && $fresh['cache'] === 'MISS' && $fresh['body']['freeSeats'] === 1);
printf("\nИтого: %d прошло, %d не прошло\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
