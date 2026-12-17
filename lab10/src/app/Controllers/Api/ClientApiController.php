<?php
declare(strict_types=1);

namespace App\Controllers\Api;

final class ClientApiController extends PeopleApiController
{
    protected const RESOURCE = 'clients';

    protected function rules(): array
    {
        return [
            'name' => [fn($v) => $this->text($v, 3, 100), 'Введите имя от 3 до 100 символов'],
            'email' => [fn($v) => is_string($v) && strlen(trim($v)) <= 254 && filter_var(trim($v), FILTER_VALIDATE_EMAIL) !== false,
                'Укажите корректный email'],
            'phone' => [fn($v) => is_string($v) && preg_match('/\A\+?[0-9() -]{7,24}\z/', trim($v))
                && strlen(preg_replace('/\D/', '', $v)) >= 7, 'Введите телефон с 7 или более цифрами'],
        ];
    }
}
