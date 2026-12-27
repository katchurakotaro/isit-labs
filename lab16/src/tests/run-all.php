<?php
declare(strict_types=1);
$options=getopt('',['url:','skip-search','skip-analytics','skip-docs']);
$base=$options['url']??'http://127.0.0.1:8000';
$root=dirname(__DIR__);$total=0;
function run(array $args,bool $count=false):void{
    global $root,$total;
    echo "\n> php ".implode(' ',$args)."\n";
    $p=proc_open([PHP_BINARY,...$args],[1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    echo $out,$err;
    if(proc_close($p)!==0)exit(1);
    if($count){
        if(preg_match('/Итого:\s*(\d+) прошло,\s*0 не прошло/u',$out,$m))$total+=(int)$m[1];
        else $total+=substr_count($out,'PASS');
    }
}
foreach(['api-tests','cache-tests','events-tests','ai-tests'] as $test){run(['bin/reset-db.php']);run(['tests/'.$test.'.php',$base],true);}
run(['bin/ai-check.php','--stub'],true);
if(!isset($options['skip-search'])){run(['bin/reset-db.php']);run(['tests/search-tests.php',$base],true);}
if(!isset($options['skip-analytics'])){
    run(['bin/reset-db.php']);run(['tests/analytics-tests.php',$base,'live'],true);
    run(['bin/reset-db.php']);run(['bin/seed-events.php']);run(['bin/seed-search-events.php']);run(['bin/export-events.php','--all']);run(['tests/analytics-tests.php',$base,'compare'],true);
}
run(['bin/reset-db.php']);
$e2e=['tests/e2e-tests.php','--url='.$base];
foreach(['skip-search','skip-analytics'] as $flag)if(isset($options[$flag]))$e2e[]='--'.$flag;
run($e2e,true);
if(!isset($options['skip-docs']))run(['tests/docs-check.php'],true);
echo "\nRUN-ALL: $total проверок, 0 ошибок\n";
