<?php

class AuthMiddleware
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');

        $params = session_get_cookie_params();
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        session_start();
    }

    public static function check(): void
    {
        self::startSession();

        $userId = self::userId();
        if ($userId === null) {
            json_response([
                'error' => 'Unauthorized. Please log in first.'
            ], 401);
        }

        $statement = db()->prepare(
            'SELECT role, status FROM users WHERE id = ? LIMIT 1'
        );
        $statement->execute([$userId]);
        $user = $statement->fetch();
        if (!$user ||
            $user['status'] !== 'active' ||
            $user['role'] !== self::role()) {
            $_SESSION = [];
            session_destroy();
            json_response([
                'error' => 'Your account is no longer authorized. Please log in again.'
            ], 401);
        }
    }

    public static function userId(): ?int
    {
        self::startSession();

        $userId = $_SESSION['user_id'] ?? null;
        if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
            return null;
        }

        $userId = (int) $userId;

        return $userId > 0 ? $userId : null;
    }

    public static function role(): ?string
    {
        self::startSession();

        $role = $_SESSION['user_role'] ?? null;

        return is_string($role) && in_array(
            $role,
            ['startup', 'investor', 'admin'],
            true
        ) ? $role : null;
    }

    public static function requireRole(string $role): void
    {
        self::check();

        if (self::role() !== $role) {
            json_response(['error' => 'Forbidden'], 403);
        }
    }

    public static function requireApproved(): void
    {
        self::check();

        $statement = db()->prepare(
            'SELECT verification_status FROM users WHERE id = ? LIMIT 1'
        );
        $statement->execute([self::userId()]);
        $status = $statement->fetchColumn();

        if ($status !== 'APPROVED') {
            json_response([
                'error' => 'Your verification application must be approved before using this feature.',
                'verification_status' => $status ?: 'INCOMPLETE',
            ], 403);
        }
    }
}
