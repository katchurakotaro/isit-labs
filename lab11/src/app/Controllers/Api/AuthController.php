<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\{Auth,Json};

final class AuthController
{
    public function login(): void { jsonResponse(Auth::login(Json::object())); }
    public function me(): void { jsonResponse(['user'=>actor()]); }
    public function logout(): void { Auth::logout(); jsonResponse(null,204); }
}
