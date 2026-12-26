<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__)); define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php'; require APP_PATH.'/helpers.php';
use App\Ai\{AiFeatures,AiGuard,AiService};
use App\Models\ClassRepository;

$feature=$argv[1]??'summary';
if ($feature==='redact') {
    echo AiGuard::redact('anna@example.test Bearer abcdefghijk sk-example-secret +7 (900) 123-45-67 password=demo').PHP_EOL;
    exit;
}
$class=in_array($feature,['summary','classify','preparation'],true)?(new ClassRepository())->find((int)($argv[2]??1)):null;
$prompt=match($feature) {
    'summary'=>AiFeatures::summaryPrompt($class),
    'describe'=>AiFeatures::describePrompt($argv[2]??'Йога'),
    'classify'=>AiFeatures::classifyPrompt($class),
    'preparation'=>AiFeatures::preparationPrompt($class),
    default=>throw new RuntimeException('Неизвестная функция')
};
echo "SYSTEM\n".$prompt[0]."\nUSER\n".$prompt[1]."\n";
$answer=AiService::ask($feature,$prompt);
$result=match($feature) {
    'classify'=>AiFeatures::parseClassification($answer['text']),
    'preparation'=>AiFeatures::parsePreparation($answer['text']),
    default=>$answer['text']
};
echo json_encode(['result'=>$result,'cached'=>$answer['cached'],'model'=>$answer['model']],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL;
