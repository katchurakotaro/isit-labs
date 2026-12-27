<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Models\BookingRepository;
use App\Models\ReadCache;

final class BookingController extends ApiController
{
    public function book(string $id): void
    {
        requireRole('client');
        $id = $this->id($id);
        $result = (new BookingRepository())->change($id, actor()['client_id'], false);
        ReadCache::classChanged($id);
        \App\Core\Events::log('booking_created','Запись на занятие',['entity_type'=>'class','entity_id'=>$id]);
        jsonResponse($result);
    }

    public function cancel(string $id): void
    {
        requireRole('client');
        $id = $this->id($id);
        $result = (new BookingRepository())->change($id, actor()['client_id'], true);
        ReadCache::classChanged($id);
        \App\Core\Events::log('booking_cancelled','Отмена записи',['entity_type'=>'class','entity_id'=>$id]);
        jsonResponse($result);
    }

    public function mine(): void
    {
        requireRole('client');
        jsonResponse((new BookingRepository())->forClient(actor()['client_id']));
    }

    public function membership(): void
    {
        requireRole('client');
        jsonResponse((new BookingRepository())->membership(actor()['client_id']));
    }

    public function participants(string $id): void
    {
        requireRole('trainer');
        jsonResponse((new BookingRepository())->participants($this->id($id),actor()['trainer_id']));
    }
}
