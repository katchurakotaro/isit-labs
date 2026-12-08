<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Models\ClassRepository;

final class ProfileController extends Controller
{
    public function select(): void
    {
        $this->change();
        $role = $_POST['profile'] ?? '';
        if (!is_string($role) || !array_key_exists($role, profileNames())) {
            throw new \App\Core\RequestError(422, 'Неизвестный учебный профиль');
        }
        $_SESSION['profile'] = $role;
        redirect(route('classes.index'));
    }

    public function membership(): void
    {
        $this->requireRole('client');
        $data = $this->store->read();
        $client = ClassRepository::findBy($data['clients'], 'id', clientId());
        $pass = ClassRepository::findBy($data['memberships'], 'clientId', clientId());
        view('membership', ['title' => 'Профиль и абонемент', 'client' => $client, 'pass' => $pass]);
    }

    public function bookings(): void
    {
        $this->requireRole('client');
        $data = $this->store->read();
        $rows = [];
        foreach ($data['bookings'] as $record) {
            if ($record['clientId'] === clientId()) {
                $rows[] = $record + ['class' => ClassRepository::card($data, $record['classId'], clientId())];
            }
        }
        view('bookings', ['title' => 'Мои записи', 'rows' => array_reverse($rows)]);
    }
}
