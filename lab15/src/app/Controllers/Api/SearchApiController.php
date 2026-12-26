<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\{Events,Pg,RequestError,Search};
use App\Models\ClassRepository;

final class SearchApiController extends ApiController
{
    public function index(): void
    {
        $q=$this->queryString('q');
        if ($q==='' || mb_strlen($q)>200) throw new RequestError(422,'Введите запрос длиной до 200 символов');
        $limit=$this->queryNumber('limit',10,100);
        $offset=filter_var($_GET['offset']??'0',FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>9900]]);
        if ($offset===false || $limit+$offset>10000) throw new RequestError(422,'Слишком большое смещение');
        $filter=[];
        foreach (['status'=>ClassRepository::STATUSES,'type'=>ClassRepository::TYPES] as $key=>$allowed) {
            $value=$this->queryString($key);
            if ($value!=='') {
                if (!isset($allowed[$value])) throw new RequestError(422,'Неизвестный фильтр');
                $filter[$key]=$value;
            }
        }
        $trainer=actor()['trainer_id'];
        if (isset($_GET['trainerId'])) {
            $requested=$this->queryNumber('trainerId',1,2147483647);
            if ($trainer!==null && $trainer!==$requested) throw new RequestError(403,'Чужой тренер');
            $trainer=$requested;
        }
        if ($trainer!==null) $filter['trainer_id']=$trainer;
        $start=microtime(true);
        $engine='opensearch';
        try {
            if (config('queue_debug') && ($_SERVER['HTTP_X_SEARCH_MODE']??'')==='postgres') throw new \RuntimeException('Режим сравнения',503);
            $result=Search::search($q,$filter,$limit,$offset);
            // После переназначения занятия старая копия не должна раскрывать его предыдущему тренеру.
            if (actor()['role']==='trainer') {
                $ids=array_column($result['results'],'id');
                if ($ids) {
                    $allowed=Pg::query('SELECT id FROM classes WHERE trainer_id=? AND id IN ('.implode(',',array_fill(0,count($ids),'?')).')',[$trainer,...$ids])->fetchAll();
                    $result['results']=array_values(array_filter($result['results'],fn($r)=>in_array($r['id'],array_column($allowed,'id'),true)));
                }
            }
        } catch (\RuntimeException $e) {
            if ($e->getCode()!==503) throw $e;
            $engine='postgres';$result=Search::postgres($q,$filter,$limit,$offset);
        }
        $ms=round((microtime(true)-$start)*1000,2);
        // Не сохранять запросы, которые выглядят как email/секрет или телефон.
        $logged=preg_match('/(?:@|\\d{6,}|[a-f0-9]{32,}|\\b(?:password|token|bearer|пароль|токен)\\b)/iu',$q) ? '[скрыто]' : mb_substr($q,0,120);
        Events::log('search','Поиск занятий',['details'=>['query'=>$logged,'found'=>$result['total'],'took_ms'=>$ms,'engine'=>$engine]]);
        header('X-Search-Engine: '.$engine);
        jsonResponse($result+['engine'=>$engine,'took_ms'=>$ms,'message'=>$result['total']===0 ? 'Ничего не найдено' : null]);
    }
}
