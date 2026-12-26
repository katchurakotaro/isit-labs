<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Ai\{AiException,AiFeatures,AiService};
use App\Core\Pg;
use App\Models\AiJobRepository;

final class AiSummaryJob
{
    public function handle(array $payload,string $jobId,int $attempt): void
    {
        $id=(int)$payload['job_id'];
        $jobs=new AiJobRepository();
        $job=$jobs->find($id);
        if ($job===null || in_array($job['status'],['done','failed'],true)) return;
        $jobs->markProcessing($id);
        try {
            $trainer=Pg::one('SELECT id,name FROM trainers WHERE id=?',[$job['entity_id']]);
            if (!$trainer) throw new AiException('Тренер не найден',404);
            $classes=Pg::query('SELECT id,title,status FROM class_overview WHERE trainer_id=? ORDER BY id',[$trainer['id']])->fetchAll();
            $answer=AiService::ask('schedule_summary',AiFeatures::schedulePrompt($trainer,$classes),['user_id'=>$job['user_id'],'entity_type'=>'trainer','entity_id'=>$trainer['id']]);
            $jobs->markDone($id,$answer['text']);
        } catch (AiException $e) {
            $jobs->markFailed($id,'AI-сервис не выполнил запрос (код '.$e->getCode().')');
        } catch (\Throwable $e) {
            $jobs->markFailed($id,'Ошибка обработки расписания');
            throw $e;
        }
    }
}
