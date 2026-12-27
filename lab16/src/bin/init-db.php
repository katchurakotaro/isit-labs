<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\{Pg,Search,ClickHouse};
$db=Pg::db();
$db->query('SELECT pg_advisory_lock(161616)');
try {
    if (Pg::one("SELECT to_regclass('fitness_lab16.users') AS tab")['tab']!==null) {
        echo "База уже создана: данные не тронуты.\n";
        exit(0);
    }
    if (Pg::one("SELECT 1 FROM pg_namespace WHERE nspname='fitness_lab16'")) throw new RuntimeException('Неполная схема. Требуется явная миграция.');
    Pg::transaction(function() use($db) {
        foreach (['schema','seed'] as $file) $db->exec(file_get_contents(BASE_PATH.'/sql/'.$file.'.sql'));
    });
    echo "База создана с учебными данными.\n";
    if (config('search')['enabled']) {
        try { Search::reindexAll(); } catch (Throwable $e) { fwrite(STDERR,"OpenSearch: выполните reindex.php после запуска службы.\n"); }
    }
    if (ClickHouse::enabled()) {
        try {
            ClickHouse::request('CREATE DATABASE IF NOT EXISTS analytics','',['database'=>'default']);
            $text=preg_replace('/--.*$/m','',file_get_contents(BASE_PATH.'/sql/clickhouse-schema.sql'));
            foreach(array_filter(array_map('trim',explode(';',$text))) as $sql) ClickHouse::execute($sql);
        } catch(Throwable $e) { fwrite(STDERR,"ClickHouse: выполните clickhouse-init.php после запуска службы.\n"); }
    }
} finally {
    $db->query('SELECT pg_advisory_unlock(161616)');
}
