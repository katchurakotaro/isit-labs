<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$pdo = App\Core\Database::connection();
$pdo->beginTransaction();
try {
    foreach (['schema', 'seed'] as $part) {
        $pdo->exec(file_get_contents(BASE_PATH . '/sql/' . $part . '.sql'));
        echo "Выполнен sql/$part.sql\n";
    }
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

printf("Удалено ключей приложения: %d\n", App\Core\Cache::flushApp());

foreach (['default', 'reports', 'search', 'analytics', 'smoke'] as $queue) App\Core\Queue::flush($queue);
App\Core\Queue::redis()->del('export:scheduled','export:lock');
$rateRedis=App\Core\Queue::redis();
$prefix=config('queue')['prefix'];
$cursor=null;
do {
    foreach ($rateRedis->scan($cursor,$prefix.'ai:rate:*',100) ?: [] as $key) $rateRedis->del(substr($key,strlen($prefix)));
} while ($cursor !== 0);
echo "Очереди очищены.\n";

foreach (glob(BASE_PATH . '/storage/reports/report-*') ?: [] as $file) {
    if (is_file($file)) unlink($file);
}

try {
    $indexed=App\Core\Search::reindexAll();
    printf("Поисковый индекс: %s, документов: %d\n",$indexed['index'],$indexed['count']);
} catch (Throwable $error) {
    fwrite(STDERR,"Индекс поиска не обновлён: ".$error->getMessage().PHP_EOL);
}

if (App\Core\ClickHouse::enabled()) {
    App\Core\ClickHouse::request('CREATE DATABASE IF NOT EXISTS analytics','',['database'=>'default']);
    $text=preg_replace('/--.*$/m','',file_get_contents(BASE_PATH.'/sql/clickhouse-schema.sql'));
    foreach (array_filter(array_map('trim',explode(';',$text))) as $sql) App\Core\ClickHouse::execute($sql);
    App\Core\ClickHouse::execute('TRUNCATE TABLE events');
    App\Core\ClickHouse::execute('DROP TABLE IF EXISTS events_big');
    echo "ClickHouse: учебные данные сброшены.\n";
}
