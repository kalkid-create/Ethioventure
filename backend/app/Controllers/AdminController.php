
<?php

require_once __DIR__ . '/../Middleware/AdminMiddleware.php';
require_once __DIR__ . '/../Models/User.php';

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
