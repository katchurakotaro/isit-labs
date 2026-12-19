<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\{Pg, Queue, RequestError};
use App\Jobs\{Jobs, ReportJob};

final class AsyncController extends ApiController
{
    public function notifications(): void
    {
        requireRole('trainer');
        jsonResponse(Pg::query('SELECT message,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC',
            [actor()['id']])->fetchAll());
    }

    public function create(): void
    {
        requireRole('admin');
        $id = Pg::one('INSERT INTO report_requests(user_id) VALUES (?) RETURNING id', [actor()['id']])['id'];
        $job = Jobs::dispatch('report', ['id'=>$id]);
        if ($job === null) {
            Pg::query("UPDATE report_requests SET status='failed',error='Очередь недоступна' WHERE id=?", [$id]);
            throw new RequestError(503, 'Очередь отчётов недоступна');
        }
        header('Location: /api/reports/' . $id);
        header('X-Job-Id: ' . $job);
        \App\Core\Events::log('report_requested','Заказан отчёт',['entity_type'=>'report','entity_id'=>$id]);
        jsonResponse($this->report((string) $id), 202);
    }

    public function show(string $id): void
    {
        jsonResponse($this->report($id));
    }

    public function download(string $id): void
    {
        $row = $this->report($id);
        if ($row['status'] !== 'done') throw new RequestError(409, 'Отчёт ещё недоступен');
        $path = ReportJob::path($row['id']);
        if (!is_file($path)) throw new RequestError(404, 'Файл отчёта отсутствует');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="report-' . $row['id'] . '.csv"');
        if (readfile($path) !== false) \App\Core\Events::log('report_downloaded','Скачан отчёт',['entity_type'=>'report','entity_id'=>$row['id']]);
    }

    public function stats(): void
    {
        requireRole('admin');
        jsonResponse(['default'=>Queue::stats(), 'reports'=>Queue::stats('reports'),'search'=>Queue::stats('search'),'analytics'=>Queue::stats('analytics')]);
    }

    private function report(string $id): array
    {
        requireRole('admin');
        return Pg::one('SELECT id,status,rows_count,error FROM report_requests WHERE id=?', [$this->id($id)])
            ?? throw new RequestError(404, 'Отчёт не найден');
    }
}
