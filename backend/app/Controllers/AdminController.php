
<?php

require_once __DIR__ . '/../Middleware/AdminMiddleware.php';
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/NotificationService.php';

class AdminController
{
    private User $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    /**
     * Get all registered users.
     */
    public function users(): void
    {
        AdminMiddleware::check();

        try {
            $users = $this->userModel->getAllForAdmin();

            json_response([
                'items' => $users
            ]);

        } catch (PDOException $e) {
            error_log('Admin users error: ' . $e->getMessage());

            json_response([
                'error' => 'Unable to retrieve users.'
            ], 500);
        }
    }

    public function updateUserStatus(string $id): void
    {
        AdminMiddleware::check();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'User not found'], 404);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input) || !is_string($input['status'] ?? null)) {
            json_response(['error' => 'A valid status is required'], 422);
        }

        try {
            $updated = $this->userModel->updateStatusForAdmin(
                (int) $id,
                trim($input['status'])
            );
            if (!$updated) {
                json_response(['error' => 'User not found or status unchanged'], 404);
            }
            json_response([
                'message' => 'User account status updated.',
                'item' => [
                    'id' => (int) $id,
                    'status' => trim($input['status']),
                ],
            ]);
        } catch (InvalidArgumentException $error) {
            json_response(['error' => $error->getMessage()], 422);
        } catch (PDOException $error) {
            error_log('Admin status update failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to update account status'], 500);
        }
    }

    public function verificationApplications(): void
    {
        AdminMiddleware::check();
        $role = $_GET['role'] ?? null;
        $status = $_GET['status'] ?? null;

        $sql = 'SELECT va.id, va.user_id, va.role, va.status,
                       va.application_data, va.rejection_reason,
                       va.submitted_at, va.reviewed_at, va.updated_at,
                       u.name, u.email
                FROM verification_applications va
                INNER JOIN users u ON u.id = va.user_id';
        $conditions = [];
        $parameters = [];
        if (is_string($role) && in_array($role, ['startup', 'investor'], true)) {
            $conditions[] = 'va.role = ?';
            $parameters[] = $role;
        }
        if (is_string($status) && in_array(
            $status,
            ['INCOMPLETE', 'PENDING', 'APPROVED', 'REJECTED'],
            true
        )) {
            $conditions[] = 'va.status = ?';
            $parameters[] = $status;
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY va.submitted_at IS NULL, va.submitted_at DESC';

        $statement = db()->prepare($sql);
        $statement->execute($parameters);
        $items = $statement->fetchAll();
        foreach ($items as &$item) {
            $item['application_data'] = json_decode(
                (string) $item['application_data'],
                true
            ) ?: [];

            $documents = db()->prepare(
                'SELECT id, title, document_category, file_type, created_at
                 FROM documents
                 WHERE application_id = ?
                 ORDER BY created_at DESC'
            );
            $documents->execute([(int) $item['id']]);
            $item['documents'] = $documents->fetchAll();
        }
        unset($item);

        json_response(['items' => $items]);
    }

    public function reviewVerification(string $id): void
    {
        AdminMiddleware::check();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Application not found'], 404);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        $status = $input['status'] ?? null;
        $reason = trim((string) ($input['rejection_reason'] ?? ''));
        if (!is_string($status) ||
            !in_array($status, ['APPROVED', 'REJECTED'], true)) {
            json_response(['error' => 'Choose APPROVED or REJECTED'], 422);
        }
        if ($status === 'REJECTED' && $reason === '') {
            json_response(['error' => 'A rejection reason is required'], 422);
        }

        $pdo = db();
        $application = $pdo->prepare(
            'SELECT user_id, role FROM verification_applications
             WHERE id = ? AND status = ?
             LIMIT 1'
        );
        $application->execute([(int) $id, 'PENDING']);
        $record = $application->fetch();
        if ($record === null) {
            json_response(['error' => 'Pending application not found'], 404);
        }

        try {
            $pdo->beginTransaction();
            $reviewedBy = (int) AuthMiddleware::userId();
            $updateApplication = $pdo->prepare(
                'UPDATE verification_applications
                 SET status = ?, rejection_reason = ?, reviewed_at = ?,
                     reviewed_by = ?
                 WHERE id = ?'
            );
            $updateApplication->execute([
                $status,
                $status === 'REJECTED' ? $reason : null,
                gmdate('Y-m-d H:i:s'),
                $reviewedBy,
                (int) $id,
            ]);

            $updateUser = $pdo->prepare(
                'UPDATE users
                 SET verification_status = ?,
                     verification_reviewed_at = ?,
                     verification_rejection_reason = ?
                 WHERE id = ?'
            );
            $updateUser->execute([
                $status,
                gmdate('Y-m-d H:i:s'),
                $status === 'REJECTED' ? $reason : null,
                (int) $record['user_id'],
            ]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Verification review failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to review application'], 500);
        }

        $title = $status === 'APPROVED'
            ? 'Verification application approved'
            : 'Verification application rejected';
        $body = $status === 'APPROVED'
            ? 'Your verification application was approved.'
            : 'Your verification application was rejected: ' . $reason;
        (new NotificationService())->notify(
            (int) $record['user_id'],
            $title,
            $body,
            'verification_' . strtolower($status),
            'verification_application',
            (int) $id,
            '/pages/' . $record['role'] . '/verification.html'
        );

        json_response([
            'message' => 'Application ' . strtolower($status) . ' successfully.',
            'status' => $status,
        ]);
    }

    /**
     * Get admin dashboard statistics.
     */
    public function reports(): void
    {
        AdminMiddleware::check();

        try {
            $stats = $this->userModel->getAdminStatistics();

            json_response([
                'report' => [
                    'stats' => [
                        'total_users' => (int) ($stats['total_users'] ?? 0),
                        'total_startups' => (int) ($stats['total_startups'] ?? 0),
                        'total_investors' => (int) ($stats['total_investors'] ?? 0),

                        'verified_startups' => (int) ($stats['verified_startups'] ?? 0),
                        'pending_startups' => (int) ($stats['pending_startups'] ?? 0),

                        'verified_investors' => (int) ($stats['verified_investors'] ?? 0),
                        'pending_investors' => (int) ($stats['pending_investors'] ?? 0),
                        'total_funding_requests' => (int) ($stats['total_funding_requests'] ?? 0),
                        'funding_requested' => (float) ($stats['funding_requested'] ?? 0),
                        'total_investments' => (float) ($stats['total_investments'] ?? 0),
                        'total_matches' => (int) ($stats['total_matches'] ?? 0),
                        'successful_matches' => (int) ($stats['successful_matches'] ?? 0),
                        'pending_connections' => (int) ($stats['pending_connections'] ?? 0),
                    ]
                ]
            ]);

        } catch (PDOException $e) {
            error_log('Admin reports error: ' . $e->getMessage());

            json_response([
                'error' => 'Unable to retrieve dashboard reports.'
            ], 500);
        }
    }
}
