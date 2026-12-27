<?php
declare(strict_types=1);
namespace App\Core;

final class Auth
{
    public static function login(array $data): array
    {
        $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $user = Pg::one('SELECT id,name,email,role,client_id,trainer_id,password_hash FROM users WHERE lower(email)=lower(?)', [$email]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            Events::log('login_failed','Неудачная попытка входа',[
                'user_id'=>$user['id'] ?? null,
                'details'=>['email'=>filter_var($email,FILTER_VALIDATE_EMAIL) ? $email : null,
                    'reason'=>$user ? 'wrong_password' : 'unknown_email']
            ]);
            throw new RequestError(401, 'Неверный email или пароль');
        }
        $token = bin2hex(random_bytes(32));
        Pg::query("INSERT INTO auth_tokens(token_hash,user_id,expires_at) VALUES (?,?,now()+make_interval(secs => ?))",
            [hash('sha256', $token), $user['id'], config('token_ttl')]);
        Events::log('login','Успешный вход',[
            'user_id'=>$user['id'],'entity_type'=>'user','entity_id'=>$user['id'],
            'details'=>['email'=>$user['email'],'role'=>$user['role']]
        ]);
        unset($user['password_hash']);
        return ['token' => $token, 'user' => $user];
    }

    public static function requireUser(): array
    {
        if (!preg_match('/\ABearer ([a-f0-9]{64})\z/i', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $matches)) {
            throw new RequestError(401, 'Требуется вход');
        }
        $user = Pg::one('SELECT u.id,u.name,u.email,u.role,u.client_id,u.trainer_id FROM users u
            JOIN auth_tokens t ON t.user_id=u.id WHERE t.token_hash=? AND t.expires_at>now()', [hash('sha256', $matches[1])]);
        if (!$user) throw new RequestError(401, 'Сессия истекла');
        self::$token = $matches[1];
        return $user;
    }

    private static string $token;

    public static function logout(): void
    {
        Pg::query('DELETE FROM auth_tokens WHERE token_hash=?', [hash('sha256', self::$token)]);
    }
}
