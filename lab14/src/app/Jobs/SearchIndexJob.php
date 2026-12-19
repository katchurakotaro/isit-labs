<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\{Search,Pg};

final class SearchIndexJob
{
    public function handle(array $payload,string $jobId,int $attempt): void
    {
        Search::locked(function () use ($payload) {
            if (isset($payload['class_id'])) {
                $id=(int)$payload['class_id'];
                $row=Pg::one(Search::SELECT.' WHERE c.id=?',[$id]);
                if ($row) Search::indexDocument($row); else Search::deleteDocument($id);
            } else {
                $last=0;
                do {
                    $rows=Pg::query(Search::SELECT.' WHERE c.trainer_id=? AND c.id>? ORDER BY c.id LIMIT 1000',[(int)$payload['trainer_id'],$last])->fetchAll();
                    if ($rows) { Search::bulk($rows,Search::alias()); $last=(int)end($rows)['id']; }
                } while (count($rows)===1000);
                Search::checked('POST','/'.Search::alias().'/_refresh');
            }
        });
    }
}
