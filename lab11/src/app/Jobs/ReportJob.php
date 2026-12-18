<?php
declare(strict_types=1);
namespace App\Jobs;

use App\Core\Pg;

final class ReportJob
{
    public static function path(int $id): string
    {
        return BASE_PATH . '/storage/reports/report-' . $id . '.csv';
    }

    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $id = (int) $payload['id'];
        if (!Pg::query("UPDATE report_requests SET status='processing',error=NULL WHERE id=? AND status<>'done'", [$id])->rowCount()) return;
        $path = self::path($id);
        $tmp = $path . '.' . $jobId . '.tmp';
        try {
            Jobs::pause(config('queue')['report_seconds']);
            $rows = Pg::query('SELECT id,title,class_date,start_time,room,status FROM class_overview ORDER BY id');
            $stream = fopen($tmp, 'wb');
            if ($stream === false) throw new \RuntimeException('Не удалось открыть CSV');
            try {
                if (fwrite($stream, "\xEF\xBB\xBF") !== 3 || fputcsv($stream, ['ID','Занятие','Дата','Время','Зал','Статус'], ';', '"', '') === false) {
                    throw new \RuntimeException('Не удалось записать заголовок CSV');
                }
                $count = 0;
                while ($row = $rows->fetch(\PDO::FETCH_NUM)) {
                    $row[1] = preg_match('/^[=+\-@\t\r\n]/', $row[1]) ? "'" . $row[1] : $row[1];
                    if (fputcsv($stream, $row, ';', '"', '') === false) throw new \RuntimeException('Не удалось записать строку CSV');
                    $count++;
                }
                if (!fflush($stream)) throw new \RuntimeException('Не удалось сохранить CSV');
            } finally {
                fclose($stream);
            }
            if (!rename($tmp,$path)) throw new \RuntimeException('Не удалось опубликовать CSV');
            Pg::query("UPDATE report_requests SET status='done',rows_count=? WHERE id=?", [$count,$id]);
        } catch (\Throwable $e) {
            if (is_file($tmp)) unlink($tmp);
            $status = $attempt >= config('queue')['max_attempts'] ? 'failed' : 'queued';
            Pg::query('UPDATE report_requests SET status=?,error=? WHERE id=?', [$status,'Не удалось сформировать отчёт',$id]);
            throw $e;
        }
    }
}
