<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\{ClickHouse,Pg,Queue};

final class EventsExportJob
{
    public static function exportBatch(): int
    {
        $last=(int)ClickHouse::query('SELECT max(id) AS id FROM events')[0]['id'];
        $rows=Pg::query("SELECT e.id,to_char(e.occurred_at AT TIME ZONE 'UTC','YYYY-MM-DD HH24:MI:SS.MS') AS occurred_at,
            e.type,e.category,COALESCE(e.user_id,0) AS user_id,COALESCE(u.name,'') AS user_name,
            COALESCE(u.role,'') AS user_role,COALESCE(e.entity_type,'') AS entity_type,
            COALESCE(e.entity_id,0) AS entity_id,e.description,e.details::text AS details,COALESCE(e.ip,'') AS ip,
            COALESCE(e.request_id,'') AS request_id FROM events e LEFT JOIN users u ON e.user_id=u.id
            WHERE e.id>? ORDER BY e.id LIMIT ?",[$last,(int)config('clickhouse')['export_batch']])->fetchAll();
        return ClickHouse::insert('events',$rows);
    }

    public static function exportAll(?callable $progress=null): int
    {
        // Общая блокировка для CLI и воркера защищает даже экспорт дольше TTL Redis.
        Pg::db()->query('SELECT pg_advisory_lock(1414141)');
        try {
            $total=0;
            while (($n=self::exportBatch())>0) {
                $total+=$n;
                if($progress) $progress($n,$total);
            }
            return $total;
        } finally { Pg::db()->query('SELECT pg_advisory_unlock(1414141)'); }
    }

    public function handle(array $payload,string $jobId,int $attempt): void
    {
        $redis=Queue::redis();
        $redis->del('export:scheduled');
        if (!$redis->set('export:lock',$jobId,['nx','ex'=>300])) throw new \RuntimeException('Выгрузка уже выполняется');
        try {
            self::exportAll();
        } catch (\RuntimeException $e) {
            if ($e->getCode()!==503) throw $e;
            error_log('Выгрузка отложена: ClickHouse недоступен');
        } finally {
            $redis->eval("if redis.call('GET',KEYS[1])==ARGV[1] then return redis.call('DEL',KEYS[1]) end return 0",['export:lock',$jobId],1);
        }
    }
}
