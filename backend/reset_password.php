
<?php

require_once __DIR__ . '/app/Helpers/functions.php';
require_once __DIR__ . '/app/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/app/Helpers/security.php';

AuthMiddleware::check();

$userId = AuthMiddleware::userId();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token first.
    $token = $_POST['csrf_token'] ?? null;

    if (!verify_csrf_token($token)) {
        http_response_code(403);
        $message = 'Invalid security token. Please refresh the page and try again.';

    } else {

        $currentPassword = $_POST['current_password'] ?? '';
        $password = $_POST['new_password'] ?? '';

        if (!is_string($currentPassword) || $currentPassword === '') {
            $message = 'Enter your current password.';

        } elseif (!is_string($password) || strlen($password) < 8) {
            $message = 'Password must be at least 8 characters.';

        } else {

            $pdo = db();

            $stmt = $pdo->prepare(
                'SELECT password_hash FROM users WHERE id = ?'
            );

            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            if (
                !$user ||
                !password_verify_value(
                    $currentPassword,
                    $user['password_hash']
                )
            ) {
                $message = 'Current password is incorrect.';

            } else {

                $stmt = $pdo->prepare(
                    'UPDATE users SET password_hash = ? WHERE id = ?'
                );

                $stmt->execute([
                    password_hash_value($password),
                    $userId
                ]);

                session_regenerate_id(true);

                // Rotate CSRF token after password change.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $message = 'Password updated successfully.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Ethio Venture</title>
</head>
<body>

    <h2>Reset Ethio Venture Password</h2>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>"
        >

        <input
            type="password"
            name="current_password"
            placeholder="Current password"
            required
        >

        <br><br>

        <input
            type="password"
            name="new_password"
            placeholder="New password (8+ characters)"
            minlength="8"
            required
        >

        <br><br>

        <button type="submit">Update Password</button>

    </form>

    <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>

</body>
</html>
