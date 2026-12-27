<?php
declare(strict_types=1);

namespace App\Core;

final class Json
{
    public static function object(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type !== 'application/json') {
            throw new RequestError(415, 'Ожидается Content-Type: application/json');
        }
        try {
            $decoded = json_decode(file_get_contents('php://input'), false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RequestError(400, 'Некорректный JSON');
        }
        if (!$decoded instanceof \stdClass) throw new RequestError(400, 'Ожидается объект JSON');
        return (array) $decoded;
    }
}
