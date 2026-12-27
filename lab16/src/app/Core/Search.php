<?php
// HTTP-клиент адаптирован из учебного примера ЛР №13.
declare(strict_types=1);

namespace App\Core;

final class Search
{
    // Имя псевдонима: приложение всегда обращается к нему (ГОТОВО)
    public static function alias(): string
    {
        return config('search')['index'];
    }

    // ---------------------------------------------------------------------
    // Часть 1. Подключение
    // ---------------------------------------------------------------------

    // Отправляет запрос OpenSearch и возвращает ['status' => код ответа, 'json' => разобранный ответ или null].
    //   $method — 'GET', 'PUT', 'POST', 'DELETE';  $path — адрес внутри OpenSearch, например '/tasks/_search';
    //   $body   — тело: массив превращается в JSON; строка отправляется как есть (так передаётся пакет для _bulk, см. bulk());
    //   $query  — параметры адреса, например ['refresh' => 'wait_for'].
    // Если OpenSearch не отвечает (не запущен, неверный порт), метод бросает исключение с кодом 503: так же ведёт себя Queue::redis().
    public static function request(string $method, string $path, array|string|null $body = null, array $query = []): array
    {
        $c = config('search');
        if (!$c['enabled']) throw new \RuntimeException('Поиск отключён',503);
        $url = $c['url'] . $path . ($query ? '?' . http_build_query($query) : '');

        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: ' . (is_string($body) ? 'application/x-ndjson' : 'application/json');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,                    // вернуть ответ строкой, а не печатать
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => $c['connect_timeout'],   // недоступный сервер не должен «вешать» запрос
            CURLOPT_TIMEOUT        => $c['timeout'],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        $text = curl_exec($ch);
        if ($text === false) {                                 // нет связи: сервер выключен, неверный адрес или порт
            $error = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('Поиск недоступен: OpenSearch не отвечает (' . $c['url'] . '): ' . $error, 503);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'json' => json_decode($text, true)];
    }

    // Отвечает ли OpenSearch: true — да, false — нет.
    public static function ping(): bool
    {
        try {
            $r = self::request('GET', '/');                    // корневой адрес возвращает название кластера и версию
            return $r['status'] === 200 && isset($r['json']['version']['number']);
        } catch (\RuntimeException $e) {
            return false;                                      // нет связи: поиск недоступен
        }
    }

    // Версия OpenSearch для вывода в скриптах (ГОТОВО).
    public static function version(): string
    {
        try {
            return (string) (self::request('GET', '/')['json']['version']['number'] ?? '?');
        } catch (\RuntimeException $e) {
            return '?';
        }
    }


    public const SELECT = 'SELECT c.id,c.title,c.description,c.trainer_id,t.name AS trainer,
        c.type,c.capacity,s.status,s.class_date AS date,s.room
        FROM classes c JOIN trainers t ON t.id=c.trainer_id JOIN schedule s ON s.class_id=c.id';

    public static function mapping(): array
    {
        $text = ['type'=>'text','analyzer'=>'russian'];
        $integer = ['type'=>'integer'];
        $keyword = ['type'=>'keyword'];
        return ['settings'=>['number_of_shards'=>1,'number_of_replicas'=>0],
            'mappings'=>['dynamic'=>'strict','properties'=>[
                'id'=>$integer, 'title'=>$text, 'description'=>$text, 'trainer'=>$text,
                'trainer_id'=>$integer, 'type'=>$keyword, 'capacity'=>$integer,
                'status'=>$keyword, 'date'=>['type'=>'date','format'=>'yyyy-MM-dd'], 'room'=>$keyword
            ]]];
    }

    public static function checked(string $method,string $path,array|string|null $body=null,array $query=[]): array
    {
        $r=self::request($method,$path,$body,$query);
        if ($r['status'] === 503) throw new \RuntimeException('OpenSearch временно недоступен',503);
        if ($r['status'] < 200 || $r['status'] >= 300)
            throw new \RuntimeException("OpenSearch {$r['status']}: " . ($r['json']['error']['reason'] ?? $path),502);
        return $r['json'];
    }

    public static function bulk(array $docs,string $index): void
    {
        if (!$docs) return;
        $lines=[];
        foreach ($docs as $doc) {
            $lines[]=json_encode(['index'=>['_id'=>$doc['id']]],JSON_THROW_ON_ERROR);
            $lines[]=json_encode($doc,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        }
        $r=self::checked('POST','/'.$index.'/_bulk',implode("\n",$lines)."\n",
            $index===self::alias() ? ['require_alias'=>'true'] : []);
        if ($r['errors'] ?? true) throw new \RuntimeException('Ошибка элементов bulk: '.json_encode(
            array_slice(array_values(array_filter($r['items'] ?? [],fn($i)=>isset($i['index']['error']))),0,1),JSON_UNESCAPED_UNICODE),502);
    }

    // Сериализует переиндексацию с воркером. При массовой загрузке оператор останавливает изменения приложения.
    public static function locked(callable $callback): mixed
    {
        Pg::db()->query('SELECT pg_advisory_lock(131313)');
        try { return $callback(); }
        finally { Pg::db()->query('SELECT pg_advisory_unlock(131313)'); }
    }

    public static function reindexAll(): array
    {
        return self::locked(function () {
            $start=microtime(true);
            $alias=self::alias();
            $index=$alias.'_v'.bin2hex(random_bytes(6));
            self::checked('PUT','/'.$index,self::mapping());
            $switched=false;
            try {
                self::checked('PUT','/'.$index.'/_settings',['index'=>['refresh_interval'=>'-1']]);
                $last=0;$count=0;
                do {
                    $rows=Pg::query(self::SELECT.' WHERE c.id>? ORDER BY c.id LIMIT 1000',[$last])->fetchAll();
                    if ($rows) {
                        self::bulk($rows,$index);
                        $last=(int)end($rows)['id'];
                        $count+=count($rows);
                    }
                } while (count($rows)===1000);
                self::checked('PUT','/'.$index.'/_settings',['index'=>['refresh_interval'=>'1s']]);
                self::checked('POST','/'.$index.'/_refresh');
                $old=self::request('GET','/_alias/'.$alias);
                if (!in_array($old['status'],[200,404],true)) throw new \RuntimeException('Не удалось прочитать псевдоним',502);
                $actions=[];
                $names=$old['status']===200 ? array_keys($old['json']) : [];
                foreach ($names as $name) $actions[]=['remove'=>['index'=>$name,'alias'=>$alias]];
                $actions[]=['add'=>['index'=>$index,'alias'=>$alias]];
                self::checked('POST','/_aliases',['actions'=>$actions]);
                $switched=true;
                foreach ($names as $name) self::checked('DELETE','/'.$name);
                return ['index'=>$index,'count'=>$count,'seconds'=>round(microtime(true)-$start,3),'removed'=>$names];
            } catch (\Throwable $e) {
                if (!$switched) {
                    // Не удалять индекс, если ответ переключения потерян, а переключение фактически прошло.
                    try {
                        $current=self::request('GET','/_alias/'.$alias);
                        if (in_array($current['status'],[200,404],true) && !isset($current['json'][$index])) self::request('DELETE','/'.$index);
                    } catch (\Throwable) {}
                }
                throw $e;
            }
        });
    }

    public static function indexDocument(array $doc): void
    {
        self::checked('PUT','/'.self::alias().'/_doc/'.$doc['id'],$doc,['refresh'=>'wait_for','require_alias'=>'true']);
    }

    public static function deleteDocument(int $id): void
    {
        $r=self::request('DELETE','/'.self::alias().'/_doc/'.$id,null,['refresh'=>'wait_for']);
        if ($r['status']!==200 && !($r['status']===404 && ($r['json']['result']??'')==='not_found'))
            throw new \RuntimeException('Не удалось удалить документ',502);
    }

    public static function search(string $q,array $filters=[],int $limit=10,int $offset=0): array
    {
        $terms=[];
        foreach ($filters as $key=>$value) $terms[]=['term'=>[$key=>$value]];
        $body=['from'=>$offset,'size'=>$limit,'track_total_hits'=>true,
            'query'=>['bool'=>['must'=>[['multi_match'=>['query'=>$q,'fields'=>['title^3','trainer^2','description'],
                'fuzziness'=>'AUTO','operator'=>'and']]],'filter'=>$terms]],
            'sort'=>[['_score'=>'desc'],['id'=>'asc']],
            'highlight'=>['encoder'=>'html','pre_tags'=>['<mark>'],'post_tags'=>['</mark>'],
                'fields'=>['title'=>['number_of_fragments'=>0],'trainer'=>['number_of_fragments'=>0],
                    'description'=>['fragment_size'=>150,'number_of_fragments'=>1]]]];
        $r=self::checked('POST','/'.self::alias().'/_search',$body);
        return ['total'=>(int)$r['hits']['total']['value'],'results'=>array_map(fn($hit)=>$hit['_source']+[
            'score'=>round((float)$hit['_score'],3),'highlight'=>(object)array_map(fn($p)=>implode(' … ',$p),$hit['highlight']??[])
        ],$r['hits']['hits'])];
    }

    public static function postgres(string $q,array $filters=[],int $limit=10,int $offset=0): array
    {
        $pattern='%'.strtr($q,['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%';
        $where=['c.title COLLATE "und-x-icu" ILIKE ?'];
        $params=[$pattern];
        $columns=['status'=>'s.status','trainer_id'=>'c.trainer_id','type'=>'c.type'];
        foreach ($filters as $key=>$value) {
            $where[]=$columns[$key].'=?';$params[]=$value;
        }
        $where=' WHERE '.implode(' AND ',$where);
        $total=Pg::one('SELECT count(*) AS n FROM ('.self::SELECT.$where.') AS matched',$params)['n'];
        $rows=Pg::query(self::SELECT.$where.' ORDER BY c.id LIMIT ? OFFSET ?',[...$params,$limit,$offset])->fetchAll();
        return ['total'=>(int)$total,'results'=>array_map(fn($doc)=>$doc+['score'=>null,'highlight'=>(object)[]],$rows)];
    }
}
