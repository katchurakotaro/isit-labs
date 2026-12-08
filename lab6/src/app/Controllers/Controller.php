<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\RequestError;
use App\Models\FitnessStore;

abstract class Controller
{
    protected FitnessStore $store;

    public function __construct()
    {
        $this->store = new FitnessStore();
    }

    protected function id(string $id): int
    {
        $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($value === false) notFound();
        return $value;
    }

    protected function requireRole(string $role): void
    {
        $current = profile();
        if (($role === 'client' && clientId() > 0) || $current === $role) return;
        throw new RequestError(403, 'Действие недоступно для этого учебного профиля');
    }

    protected function change(): void
    {
        $token = $_POST['_token'] ?? null;
        if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
            throw new RequestError(403, 'Обновите страницу и повторите отправку формы');
        }
    }

    protected function success(string $message, string $url): never
    {
        $_SESSION['flash'] = ['message' => $message, 'path' => $url];
        redirect($url);
    }
}
