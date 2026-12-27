<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\{Pg, Events};

date_default_timezone_set('Europe/Moscow');
$options = getopt('', ['count::','days::','seed::','clear']);
$count = max(1,(int)($options['count'] ?? 20000));
$days = max(7,(int)($options['days'] ?? 30));
mt_srand((int)($options['seed'] ?? 12));
$db = Pg::db();
$users = $db->query('SELECT id,role FROM users ORDER BY id')->fetchAll();
$byRole = [];
foreach ($users as $user) $byRole[$user['role']][] = $user['id'];
if (!isset($byRole['admin'],$byRole['trainer'],$byRole['client'])) throw new RuntimeException('Сначала reset-db.php');

function weighted(array $weights): string|int
{
    $value = mt_rand(1, array_sum($weights));
    foreach ($weights as $name=>$weight) if (($value -= $weight) <= 0) return $name;
    return array_key_last($weights);
}

$today = new DateTimeImmutable('today');
$now = new DateTimeImmutable();
$dayWeights = [];
for ($d=0;$d<$days;$d++) {
    $day = $today->modify("-$d days");
    $dayWeights[$d] = (int)$day->format('N') >= 6 ? 25 : 100;
}
$hours = [1,1,1,1,1,1,3,8,17,24,26,22,14,12,18,23,25,20,16,10,5,3,2,1];
$incident = 4;
$roleWeights = ['admin'=>45,'trainer'=>15,'client'=>40];
$base = ['login'=>18,'logout'=>10,'login_failed'=>3];
$mix = [
    'admin'=>['class_created'=>9,'class_updated'=>28,'class_deleted'=>3,'trainer_created'=>2,'trainer_updated'=>4,
        'trainer_deleted'=>1,'client_created'=>3,'client_updated'=>5,'client_deleted'=>1,'report_requested'=>4,'report_downloaded'=>4],
    'trainer'=>[],
    'client'=>['booking_created'=>32,'booking_cancelled'=>10]
];
$rows = [];
for ($i=0;$i<$count;$i++) {
    do {
        $d = (int)weighted($dayWeights);
        $hour = (int)weighted($hours);
        $at = $today->modify("-$d days")->setTime($hour,mt_rand(0,59),mt_rand(0,59));
    } while ($at > $now);
    $role = weighted($roleWeights);
    $ids = $byRole[$role];
    $uid = $ids[mt_rand(0,count($ids)-1)];
    $type = mt_rand(1,1000) <= ($d === $incident ? 85 : 8) ? 'server_error' : weighted($base + $mix[$role]);
    $entity = null;
    $eid = null;
    $details = ['synthetic'=>true,'role'=>$role];
    $ip = '10.0.1.' . (10+$uid);
    if ($type === 'server_error') {
        $details += ['code'=>500,'method'=>'GET','path'=>'/api/classes'];
        if ($i % 5 === 0) $uid = null;
    } elseif ($type === 'login_failed') {
        $known = mt_rand(1,4) !== 1;
        $details['reason'] = $known ? 'wrong_password' : 'unknown_email';
        if (!$known) { $uid = null; $ip = '203.0.113.' . mt_rand(1,20); }
    } elseif (Events::TYPES[$type] === 'data') {
        $entity = explode('_',$type)[0];
        if ($entity === 'booking') $entity = 'class';
        $eid = mt_rand(1,6);
        if (str_ends_with($type,'updated')) $details['changed'] = ['status'];
    }
    $rows[] = [$at->format('Y-m-d H:i:sP'),$type,Events::TYPES[$type],$uid,$entity,$eid,
        'Учебное событие: '.$type,json_encode($details,JSON_THROW_ON_ERROR),$ip,bin2hex(random_bytes(8))];
}
$db->beginTransaction();
if (isset($options['clear'])) {
    echo 'Удалено прежних учебных событий: ' . $db->exec("DELETE FROM events WHERE details->>'synthetic'='true'") . PHP_EOL;
}
foreach (array_chunk($rows,500) as $batch) {
    $sql = 'INSERT INTO events (occurred_at,type,category,user_id,entity_type,entity_id,description,details,ip,request_id) VALUES '
        . implode(',', array_fill(0,count($batch),'(?,?,?,?,?,?,?,?,?,?)'));
    $db->prepare($sql)->execute(array_merge(...$batch));
}
$db->commit();
echo "Создано событий: $count за $days дней\n";
