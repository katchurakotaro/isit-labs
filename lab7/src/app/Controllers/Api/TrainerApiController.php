<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RequestError;
use App\Models\{ClassRepository, FitnessStore};

final class TrainerApiController extends PeopleApiController
{
    protected const RESOURCE = 'trainers';

    protected function rules(): array
    {
        return [
            'name' => [fn($v) => $this->text($v, 3, 100), 'Введите имя от 3 до 100 символов'],
            'specialty' => [fn($v) => $this->text($v, 1, 150), 'Введите специализацию до 150 символов'],
        ];
    }

    public function classes(string $id): void
    {
        $id = $this->id($id);
        $data = (new FitnessStore())->read();
        if (!ClassRepository::findBy($data['trainers'], 'id', $id)) throw new RequestError(404, 'Тренер не найден');
        $rows = [];
        foreach ($data['classes'] as $item) {
            if ($item['trainerId'] !== $id) continue;
            $row = ClassRepository::card($data, $item['id']);
            unset($row['classId'], $row['myBooking']);
            $rows[] = $row;
        }
        $this->replyList($rows);
    }
}
