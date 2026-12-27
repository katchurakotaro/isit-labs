<?php
// app/Models/AiJobRepository.php — фоновые AI-задачи (таблица ai_jobs) (ГОТОВО: менять не нужно).
// Жизнь записи: queued (создана, ждёт воркера) → processing (воркер взял) → done (в result ответ модели) или failed (в error причина).

declare(strict_types=1);

namespace App\Models;

use App\Core\Pg;

final class AiJobRepository
{
    public function create(int $userId, string $kind, ?int $entityId): array
    {
        $stmt = Pg::db()->prepare('INSERT INTO ai_jobs (user_id, kind, entity_id) VALUES (:user_id, :kind, :entity_id) RETURNING *');
        $stmt->execute(['user_id' => $userId, 'kind' => $kind, 'entity_id' => $entityId]);
        return $stmt->fetch();
    }

    public function find(int $id): ?array
    {
        $stmt = Pg::db()->prepare('SELECT * FROM ai_jobs WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function markProcessing(int $id): void
    {
        $stmt = Pg::db()->prepare("UPDATE ai_jobs SET status = 'processing', error = NULL WHERE id = :id");
        $stmt->execute(['id' => $id]);
    }

    public function markDone(int $id, string $result): void
    {
        $stmt = Pg::db()->prepare("UPDATE ai_jobs SET status = 'done', result = :result, finished_at = NOW() WHERE id = :id");
        $stmt->execute(['id' => $id, 'result' => $result]);
    }

    public function markFailed(int $id, string $error): void
    {
        $stmt = Pg::db()->prepare("UPDATE ai_jobs SET status = 'failed', error = :error, finished_at = NOW() WHERE id = :id");
        $stmt->execute(['id' => $id, 'error' => $error]);
    }
}
