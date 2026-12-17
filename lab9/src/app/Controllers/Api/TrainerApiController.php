<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\RequestError;
use App\Models\ClassRepository;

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
        if (actor()['role'] === 'trainer' && actor()['trainer_id'] !== $id) throw new RequestError(403, 'Занятия другого тренера');
        $this->repository()->find($id);
        $this->replyList((new ClassRepository())->list(['sort'=>'id'], $id));
    }
}
