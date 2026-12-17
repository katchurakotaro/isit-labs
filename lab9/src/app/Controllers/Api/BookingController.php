<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Models\BookingRepository;

final class BookingController extends ApiController
{
    public function book(string $id): void
    {
        requireRole('client');
        jsonResponse((new BookingRepository())->change($this->id($id),actor()['client_id'],false));
    }

    public function cancel(string $id): void
    {
        requireRole('client');
        jsonResponse((new BookingRepository())->change($this->id($id),actor()['client_id'],true));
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
