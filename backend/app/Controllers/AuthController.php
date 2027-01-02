<?php

require_once __DIR__ . '/../Helpers/validation.php';
require_once __DIR__ . '/../Helpers/security.php';
require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Models/Investor.php';
require_once __DIR__ . '/../Models/Startup.php';
require_once __DIR__ . '/../Services/AuthService.php';

class AuthController
{
    private function getInput(): array
    {
        $input = json_decode(file_get_contents('php://input'), true);

        return is_array($input) ? $input : $_POST;
    }

    public function me(): void
    {
        AuthMiddleware::check();

        $userId = (int) AuthMiddleware::userId();
        $statement = db()->prepare(
            'SELECT id, name, email, role, status, verification_status
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $statement->execute([$userId]);
        $user = $statement->fetch();

        if (!$user) {
            json_response(['error' => 'Account not found'], 404);
        }
        if ($user['status'] !== 'active') {
            json_response(['error' => 'Account is not active'], 403);
        }

        json_response(['user' => $user]);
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

        if ($role === 'startup' && strlen($name) < 2) {
            json_response([
                'errors' => ['name' => 'Founder name must contain at least 2 characters']
            ], 422);
        }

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

        try {
            $duplicateCheck = db()->prepare(
                'SELECT id FROM users WHERE email = ? LIMIT 1'
            );
            $duplicateCheck->execute([$email]);
            if ($duplicateCheck->fetchColumn() !== false) {
                json_response(['error' => 'Email already exists'], 409);
            }
        } catch (PDOException $error) {
            error_log('Registration duplicate check failed: ' . $error->getMessage());
            json_response(['error' => 'Registration failed'], 500);
        }

        $startupProfile = null;
        if ($role === 'startup') {
            $startupName = $data['startupName'] ?? null;
            $industry = $data['industry'] ?? null;
            $stage = $data['stage'] ?? null;
            $location = $data['location'] ?? null;
            $website = $data['website'] ?? '';
            $description = $data['description'] ?? null;
            $phone = $data['phone'] ?? '';

            $startupErrors = [];

            if (!is_string($startupName) || strlen(trim($startupName)) < 2 ||
                strlen(trim($startupName)) > 180) {
                $startupErrors['startupName'] =
                    'Startup name must contain between 2 and 180 characters.';
            }
            if (!is_string($industry) ||
                !in_array(trim($industry), Startup::ALLOWED_INDUSTRIES, true)) {
                $startupErrors['industry'] = 'Choose a supported industry.';
            }
            if (!is_string($stage) ||
                !in_array(trim($stage), Startup::ALLOWED_STAGES, true)) {
                $startupErrors['stage'] = 'Choose a supported funding stage.';
            }
            if (!is_string($location) || trim($location) === '' ||
                strlen(trim($location)) > 120) {
                $startupErrors['location'] =
                    'Location is required and must not exceed 120 characters.';
            }
            if (!is_string($website)) {
                $startupErrors['website'] = 'Website must be text.';
            } else {
                $website = trim($website);
                if ($website !== '') {
                    $scheme = strtolower((string) parse_url($website, PHP_URL_SCHEME));
                    if (!filter_var($website, FILTER_VALIDATE_URL) ||
                        !in_array($scheme, ['http', 'https'], true) ||
                        strlen($website) > 255) {
                        $startupErrors['website'] =
                            'Enter a valid HTTP or HTTPS website URL no longer than 255 characters.';
                    }
                }
            }
            if (!is_string($description) ||
                strlen(trim($description)) < 20 ||
                strlen(trim($description)) > 2000) {
                $startupErrors['description'] =
                    'Description must contain between 20 and 2000 characters.';
            }
            if (!is_string($phone)) {
                $startupErrors['phone'] = 'Phone must be text.';
            } else {
                $phone = trim($phone);
                if ($phone !== '' &&
                    (!preg_match('/^[+0-9().\-\s]{7,40}$/', $phone) ||
                        strlen(preg_replace('/\D/', '', $phone)) < 7 ||
                        strlen($phone) > 40)) {
                    $startupErrors['phone'] = 'Enter a valid phone number.';
                }
            }

            if ($startupErrors !== []) {
                json_response([
                    'error' => 'Please correct the startup fields',
                    'errors' => $startupErrors,
                ], 422);
            }

            $startupProfile = [
                'name' => trim($startupName),
                'industry' => trim($industry),
                'stage' => trim($stage),
                'location' => trim($location),
                'website' => $website,
                'description' => trim($description),
                'funding_needed' => '0.00',
                'contact_email' => $email,
                'contact_phone' => $phone,
                'founded_year' => null,
                'team_size' => null,
            ];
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
                'INSERT INTO users (
                    name, email, password_hash, role, status,
                    verification_status
                 ) VALUES (?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $name,
                $email,
                password_hash_value($password),
                $role,
                'active',
                'INCOMPLETE'
            ]);

            $userId = (int) $pdo->lastInsertId();
            if ($investorProfile !== null) {
                (new Investor())->createProfile($userId, $investorProfile);
            }
            if ($startupProfile !== null) {
                (new Startup())->createProfileWithPdo(
                    $pdo,
                    $userId,
                    $startupProfile
                );
            }

            $pdo->commit();

            json_response([
                'message' => 'Registration successful. You can sign in and complete verification.',
                'user' => [
                    'id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'status' => 'active',
                    'verification_status' => 'INCOMPLETE'
                ]
            ], 201);

        } catch (PDOException $e) {
            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorInfo = $e->errorInfo;
            $databaseMessage = is_array($errorInfo)
                ? (string) ($errorInfo[2] ?? '')
                : '';
            $duplicateEmail = $e->getCode() === '23000' &&
                (str_contains(strtolower($databaseMessage), 'users.email') ||
                    str_contains(strtolower($databaseMessage), 'for key \'email\''));
            if ($duplicateEmail) {
                json_response(['error' => 'Email already exists'], 409);
            }
            if ($e->getCode() === '23000') {
                json_response(['error' => 'Registration could not be completed'], 409);
            }
            error_log('Registration failed: ' . $e->getMessage());
            json_response(['error' => 'Registration failed'], 500);
        }
    }

    public function forgotPassword(): void
    {
        $data = $this->getInput();
        $emailValue = $data['email'] ?? null;
        $email = is_string($emailValue)
            ? strtolower(trim($emailValue))
            : '';

        $genericMessage =
            'If this email is registered, password reset instructions will be sent.';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            json_response(['message' => $genericMessage]);
        }

        $pdo = db();
        $emailHash = hash('sha256', $email);
        $ip = (string) (
            $_SERVER['HTTP_X_FORWARDED_FOR'] ??
            $_SERVER['REMOTE_ADDR'] ??
            'unknown'
        );
        $ip = trim(explode(',', $ip)[0]);
        $ipHash = hash('sha256', $ip);
        $since = gmdate('Y-m-d H:i:s', time() - 3600);

        try {
            $emailCount = $pdo->prepare(
                'SELECT COUNT(*) FROM password_reset_requests
                 WHERE email_hash = ? AND requested_at >= ?'
            );
            $emailCount->execute([$emailHash, $since]);

            $ipCount = $pdo->prepare(
                'SELECT COUNT(*) FROM password_reset_requests
                 WHERE ip_hash = ? AND requested_at >= ?'
            );
            $ipCount->execute([$ipHash, $since]);

            $allowed = (int) $emailCount->fetchColumn() < 5 &&
                (int) $ipCount->fetchColumn() < 10;

            if ($allowed) {
                $recordRequest = $pdo->prepare(
                    'INSERT INTO password_reset_requests
                     (email_hash, ip_hash, requested_at)
                     VALUES (?, ?, ?)'
                );
                $recordRequest->execute([
                    $emailHash,
                    $ipHash,
                    gmdate('Y-m-d H:i:s'),
                ]);

                $userStatement = $pdo->prepare(
                    'SELECT id, email FROM users
                     WHERE email = ? AND status = ?
                     LIMIT 1'
                );
                $userStatement->execute([$email, 'active']);
                $user = $userStatement->fetch();

                if ($user) {
                    $pdo->beginTransaction();

                    $invalidate = $pdo->prepare(
                        'UPDATE password_reset_tokens
                         SET used_at = ?
                         WHERE user_id = ? AND used_at IS NULL'
                    );
                    $invalidate->execute([
                        gmdate('Y-m-d H:i:s'),
                        (int) $user['id'],
                    ]);

                    $plainToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $plainToken);
                    $expiresAt = gmdate(
                        'Y-m-d H:i:s',
                        time() + 3600
                    );

                    $insertToken = $pdo->prepare(
                        'INSERT INTO password_reset_tokens
                         (user_id, token_hash, expires_at)
                         VALUES (?, ?, ?)'
                    );
                    $insertToken->execute([
                        (int) $user['id'],
                        $tokenHash,
                        $expiresAt,
                    ]);
                    $pdo->commit();

                    $frontendUrl = rtrim(
                        trim((string) env(
                            'FRONTEND_URL',
                            'http://localhost/Ethio%20Venture/frontend'
                        )),
                        '/'
                    );
                    if ($frontendUrl === '') {
                        throw new RuntimeException('FRONTEND_URL must be configured.');
                    }
                    $resetUrl = $frontendUrl
                        . '/pages/auth/reset-password.html?token='
                        . rawurlencode($plainToken);

                    (new AuthService())->sendPasswordResetEmail(
                        (string) $user['email'],
                        $resetUrl
                    );
                }
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset request failed');
        }

        json_response(['message' => $genericMessage]);
    }

    public function validateResetToken(string $token = ''): void
    {
        $token = is_string($token) ? trim($token) : '';
        if (!preg_match('/^[a-f0-9]{64}$/', strtolower($token))) {
            json_response(['valid' => false, 'error' => 'Invalid or expired reset token'], 400);
        }

        $statement = db()->prepare(
            'SELECT id
             FROM password_reset_tokens
             WHERE token_hash = ?
               AND used_at IS NULL
               AND expires_at >= ?
             LIMIT 1'
        );
        $statement->execute([
            hash('sha256', strtolower($token)),
            gmdate('Y-m-d H:i:s'),
        ]);
        $valid = (bool) $statement->fetchColumn();
        json_response([
            'valid' => $valid,
        ], $valid ? 200 : 400);
    }

    public function resetPassword(): void
    {
        $data = $this->getInput();
        $tokenValue = $data['token'] ?? null;
        $password = $data['password'] ?? null;
        $token = is_string($tokenValue)
            ? trim(strtolower($tokenValue))
            : '';

        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            json_response(['error' => 'Invalid or expired reset token'], 400);
        }
        if (!is_string($password) || strlen($password) < 8 ||
            strlen($password) > 255) {
            json_response([
                'error' => 'Password must contain between 8 and 255 characters',
            ], 422);
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'SELECT id, user_id
                 FROM password_reset_tokens
                 WHERE token_hash = ?
                   AND used_at IS NULL
                   AND expires_at >= ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $statement->execute([
                hash('sha256', $token),
                gmdate('Y-m-d H:i:s'),
            ]);
            $reset = $statement->fetch();

            if (!$reset) {
                $pdo->rollBack();
                json_response(['error' => 'Invalid or expired reset token'], 400);
            }

            $updatePassword = $pdo->prepare(
                'UPDATE users
                 SET password_hash = ?, status = ?
                 WHERE id = ?'
            );
            $updatePassword->execute([
                password_hash_value($password),
                'active',
                (int) $reset['user_id'],
            ]);

            $consume = $pdo->prepare(
                'UPDATE password_reset_tokens
                 SET used_at = ?
                 WHERE id = ?'
            );
            $consume->execute([
                gmdate('Y-m-d H:i:s'),
                (int) $reset['id'],
            ]);

            $invalidateOthers = $pdo->prepare(
                'UPDATE password_reset_tokens
                 SET used_at = ?
                 WHERE user_id = ?
                   AND used_at IS NULL'
            );
            $invalidateOthers->execute([
                gmdate('Y-m-d H:i:s'),
                (int) $reset['user_id'],
            ]);

            $pdo->commit();

            AuthMiddleware::startSession();
            if ((int) (AuthMiddleware::userId() ?? 0) === (int) $reset['user_id']) {
                $_SESSION = [];
                session_regenerate_id(true);
            }

            json_response([
                'message' => 'Password reset successfully. You can now sign in.',
            ]);
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset failed');
            json_response(['error' => 'Unable to reset password'], 500);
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
                'SELECT id, name, email, password_hash, role, status,
                        verification_status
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
                    'error' => 'Your account is suspended'
                ], 403);
            }

            AuthMiddleware::startSession();

            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            json_response([
                'message' => 'Login successful',
                'csrfToken' => $_SESSION['csrf_token'],
                'user' => [
                    'id' => (int) $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'verification_status' => $user['verification_status']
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
