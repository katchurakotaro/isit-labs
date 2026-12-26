<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Ai\{AiException,AiFeatures,AiService};
use App\Core\{Json,Pg,RequestError};
use App\Jobs\Jobs;
use App\Models\{AiJobRepository,ClassRepository};

final class AiApiController
{
    private function card(string $id): array
    {
        $class=(new ClassRepository())->find((int)$id);
        if (actor()['role']==='trainer' && $class['trainerId']!==actor()['trainer_id']) throw new RequestError(403,'Чужое занятие');
        return $class;
    }

    private function input(string $name,int $max): string
    {
        $value=Json::object()[$name]??null;
        if (!is_string($value) || mb_strlen(trim($value))<3 || mb_strlen($value)>$max) throw new RequestError(422,'Проверьте поле '.$name);
        return trim($value);
    }

    private function run(string $feature,array $prompt,array $options=[]): array
    {
        try { $answer=AiService::ask($feature,$prompt,$options); }
        catch (AiException $e) { $this->fail($e); }
        header('X-AI-Cache: '.($answer['cached']?'HIT':AiService::$lastCache));
        header('X-AI-Model: '.$answer['model']);
        return $answer;
    }

    private function fail(AiException $e): never
    {
        if ($e->getCode()===429) {
            header('Retry-After: '.max(1,(int)($e->retryAfter??1)));
            throw new RequestError(429,'Слишком много запросов к AI. Повторите позже.');
        }
        throw new RequestError(502,'AI-сервис недоступен или вернул неверный ответ');
    }

    private function options(array $class): array { return ['entity_type'=>'class','entity_id'=>$class['id']]; }

    public function summary(string $id): void
    {
        $class=$this->card($id);
        $answer=$this->run('summary',AiFeatures::summaryPrompt($class),$this->options($class));
        jsonResponse(['class_id'=>$class['id'],'summary'=>$answer['text'],'cached'=>$answer['cached'],'model'=>$answer['model']]);
    }

    public function describe(): void
    {
        requireRole('admin');
        $title=$this->input('title',80);
        $answer=$this->run('describe',AiFeatures::describePrompt($title));
        jsonResponse(['title'=>$title,'description'=>$answer['text'],'cached'=>$answer['cached'],'model'=>$answer['model']]);
    }

    public function classify(string $id): void
    {
        $class=$this->card($id);
        $answer=$this->run('classify',AiFeatures::classifyPrompt($class),$this->options($class));
        try { $data=AiFeatures::parseClassification($answer['text']); } catch (AiException $e) { $this->fail($e); }
        jsonResponse(['class_id'=>$class['id']]+$data+['cached'=>$answer['cached'],'model'=>$answer['model']]);
    }

    public function preparation(string $id): void
    {
        $class=$this->card($id);
        $answer=$this->run('preparation',AiFeatures::preparationPrompt($class),$this->options($class));
        try { $steps=AiFeatures::parsePreparation($answer['text']); } catch (AiException $e) { $this->fail($e); }
        jsonResponse(['class_id'=>$class['id'],'steps'=>$steps,'cached'=>$answer['cached'],'model'=>$answer['model']]);
    }

    public function ask(): void
    {
        $question=$this->input('question',300);
        $classes=AiFeatures::retrieve($question,actor()['trainer_id']);
        $answer=$this->run('ask',AiFeatures::askPrompt($question,$classes));
        preg_match_all('/\[#(\d+)\]/',$answer['text'],$m);
        $cited=array_map('intval',$m[1]);
        jsonResponse(['answer'=>$answer['text'],'sources'=>array_map(fn($c)=>['id'=>$c['id'],'title'=>$c['title'],'cited'=>in_array((int)$c['id'],$cited,true)],$classes),
            'cached'=>$answer['cached'],'model'=>$answer['model']]);
    }

    public function createScheduleSummary(string $id): void
    {
        $user=actor();
        if ($user['role']==='client' || ($user['role']==='trainer' && $user['trainer_id']!==(int)$id)) throw new RequestError(403,'Недостаточно прав');
        if (!Pg::one('SELECT id FROM trainers WHERE id=?',[(int)$id])) throw new RequestError(404,'Тренер не найден');
        $jobs=new AiJobRepository();
        $job=$jobs->create($user['id'],'schedule_summary',(int)$id);
        if (Jobs::dispatch('ai_summary',['job_id'=>$job['id']])===null) {
            $jobs->markFailed($job['id'],'Очередь недоступна');
            throw new RequestError(503,'Очередь недоступна');
        }
        header('Location: /api/ai/jobs/'.$job['id']);
        jsonResponse($jobs->find($job['id']),202);
    }

    public function showJob(string $id): void
    {
        $job=(new AiJobRepository())->find((int)$id)??throw new RequestError(404,'AI-задача не найдена');
        if ($job['user_id']!==actor()['id'] && actor()['role']!=='admin') throw new RequestError(403,'Недостаточно прав');
        jsonResponse($job);
    }

    public function status(): void
    {
        requireRole('admin');
        $c=config('ai'); $client=AiService::client();
        $key=$c[$c['mode']]['key']??'';
        jsonResponse(['mode'=>$c['mode'],'adapter'=>$client->name(),'model'=>$client->model(),'has_key'=>$key!=='','rate_limit'=>$c['rate_limit'],'cache_ttl'=>$c['cache_ttl']]);
    }
}
