<?php
declare(strict_types=1);
namespace App\Jobs;

use App\Core\Pg;

final class NotificationJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(config('queue')['notify_seconds']);
        Pg::query("INSERT INTO notifications(job_id,user_id,message)
            SELECT ?,id,? FROM users WHERE trainer_id=?
            ON CONFLICT (job_id,user_id) DO NOTHING",
            [$jobId, sprintf('Занятие «%s»: статус %s', $payload['title'], $payload['status']), $payload['trainer']]);
    }
}
