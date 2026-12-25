<?php

require_once __DIR__ . '/../Helpers/validation.php';
require_once __DIR__ . '/../Helpers/security.php';
require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Models/Investor.php';

class AuthController
{
    private function getInput(): array
    {
        $input = json_decode(file_get_contents('php://input'), true);

        return is_array($input) ? $input : $_POST;
    }
    public function register(): void
    {
        $data = $this->getInput();

        $name = $data['name'] ?? $data['fullName'] ?? null;
        $email = $data['email'] ?? null;
        $password = $data['password'] ?? null;
        $errors = [];

        if (!is_string($name) || trim($name) === '') {
            $errors['name'] = 'name is required';
        }
        if (!is_string($email) || trim($email) === '') {
            $errors['email'] = 'email is required';
        }
        if (!is_string($password) || $password === '') {
            $errors['password'] = 'password is required';
        }

        if ($errors !== []) {
            json_response(['errors' => $errors], 422);
        }

        $role = $data['role'] ?? 'startup';
        if (!is_string($role) || !in_array($role, ['startup', 'investor'], true)) {
            json_response([
                'error' => 'Invalid registration role'
            ], 422);
        }

        $name = trim($name);
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['error' => 'Invalid email address'], 422);
        }

        if (strlen($name) > 120 || strlen($email) > 190) {
            json_response(['error' => 'Name or email is too long'], 422);
        }

        if (strlen($password) < 8) {
            json_response([
                'error' => 'Password must contain at least 8 characters'
            ], 422);
        }

        $investorProfile = null;
        if ($role === 'investor' && (
            isset($data['investorType']) ||
            isset($data['investor_type']) ||
            isset($data['investmentRange']) ||
            isset($data['investment_range_min'])
        )) {
            $validation = Investor::validateProfile($data);
            if ($validation['errors'] !== []) {
                json_response([
                    'error' => 'Please correct the investor profile fields',
                    'errors' => $validation['errors'],
                ], 422);
            }
            $investorProfile = $validation['profile'];
        }

        $pdo = null;
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role)
                 VALUES (?, ?, ?, ?)'
            );

            $stmt->execute([
                $name,
                $email,
                password_hash_value($password),
                $role
            ]);

            $userId = (int) $pdo->lastInsertId();
            if ($investorProfile !== null) {
                (new Investor())->createProfile($userId, $investorProfile);
            }

            $pdo->commit();

            json_response([
                'message' => 'Registration successful. Your account is pending approval.',
                'user' => [
                    'id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'status' => 'pending'
                ]
            ], 201);

        } catch (PDOException $e) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e->getCode() === '23000') {
                json_response(['error' => 'Email already exists'], 409);
            }
            error_log('Registration failed: ' . $e->getMessage());
            json_response(['error' => 'Registration failed'], 500);
        }
    }

    public function login(): void
    {
        $data = $this->getInput();

        $errors = validate_required($data, ['email', 'password']);

        if (!empty($errors)) {
            json_response(['errors' => $errors], 422);
        }

        $email = strtolower(trim($data['email']));
        $password = (string) $data['password'];

        try {
            $pdo = db();

            $stmt = $pdo->prepare(
                'SELECT id, name, email, password_hash, role, status
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || !password_verify_value(
                $password,
                $user['password_hash']
            )) {
                json_response(['error' => 'Invalid email or password'], 401);
            }

            if ($user['status'] !== 'active') {
                json_response([
                    'error' => 'Your account is pending approval or suspended'
                ], 403);
            }

            AuthMiddleware::startSession();

            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = $user['name'];

            json_response([
                'message' => 'Login successful',
                'user' => [
                    'id' => (int) $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]);

        } catch (PDOException $e) {
            json_response(['error' => 'Login failed'], 500);
        }
    }

    public function logout(): void
    {
        AuthMiddleware::startSession();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax'
                ]
            );
        }

        session_destroy();

        json_response(['message' => 'Logged out successfully']);
    }
}
