<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

use App\Core\{Cache, Pg};

if (Pg::one("SELECT 1 FROM classes WHERE title = 'Архивная тренировка №1' LIMIT 1")) {
    fwrite(STDERR, "Архив уже загружен. Для повторной загрузки выполните php bin/reset-db.php.\n");
    exit(1);
}
Pg::db()->exec(file_get_contents(BASE_PATH . '/sql/bigdata.sql'));
Cache::flushApp();
printf("Строк в classes: %d. Строк в schedule: %d.\n",
    Pg::one('SELECT count(*) AS n FROM classes')['n'], Pg::one('SELECT count(*) AS n FROM schedule')['n']);
