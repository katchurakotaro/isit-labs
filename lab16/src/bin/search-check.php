<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__)); define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
use App\Core\Search;

if (!Search::ping()) { fwrite(STDERR,"OpenSearch недоступен\n"); exit(1); }
echo "OpenSearch отвечает: ".Search::version().PHP_EOL;
$r=Search::checked('GET','/_cluster/health');
echo 'Кластер: '.$r['status'].PHP_EOL;
$r=Search::checked('GET','/'.Search::alias().'/_count');
echo 'Документов: '.$r['count'].PHP_EOL;
