
<?php

require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Models/Notification.php';

class NotificationController
{
    private function currentUserId(): int
    {
        AuthMiddleware::check();

        return (int) AuthMiddleware::userId();
    }

    private function model(): Notification
    {
        return new Notification();
    }

    /**
     * GET /api/notifications
     */
    public function index(): void
    {
        $userId = $this->currentUserId();

        try {
            $limit = filter_var(
                $_GET['limit'] ?? 30,
                FILTER_VALIDATE_INT
            );

            $offset = filter_var(
                $_GET['offset'] ?? 0,
                FILTER_VALIDATE_INT
            );

            if (
                $limit === false ||
                $offset === false ||
                $limit < 1 ||
                $offset < 0
            ) {
                json_response([
                    'error' => 'Invalid pagination values.'
                ], 422);
            }

            $items = $this->model()->forUser(
                $userId,
                $limit,
                $offset
            );

            json_response(['items' => $items]);

        } catch (Throwable $error) {
            error_log('Notification listing failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to load notifications.'
            ], 500);
        }
    }

    /**
     * GET /api/notifications/unread-count
     */
    public function unreadCount(): void
    {
        $userId = $this->currentUserId();

        try {
            json_response([
                'unread_count' => $this->model()->unreadCount($userId)
            ]);
        } catch (Throwable $error) {
            error_log('Notification count failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to retrieve unread count.'
            ], 500);
        }
    }

    /**
     * POST /api/notifications/{id}/read
     */
    public function markRead(string $id): void
    {
        $userId = $this->currentUserId();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response([
                'error' => 'Invalid notification ID.'
            ], 400);
        }

        try {
            $updated = $this->model()->markAsRead(
                (int) $id,
                $userId
            );

            json_response([
                'message' => $updated
                    ? 'Notification marked as read.'
                    : 'Notification was already read or not found.',
                'updated' => $updated
            ]);

        } catch (Throwable $error) {
            error_log('Mark notification read failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to update notification.'
            ], 500);
        }
    }

    /**
     * POST /api/notifications/read-all
     */
    public function markAllRead(): void
    {
        $userId = $this->currentUserId();

        try {
            $updated = $this->model()->markAllAsRead($userId);

            json_response([
                'message' => 'Notifications marked as read.',
                'updated_count' => $updated
            ]);

        } catch (Throwable $error) {
            error_log('Mark all notifications read failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to update notifications.'
            ], 500);
        }
    }

    /**
     * DELETE /api/notifications/{id}
     */
    public function delete(string $id): void
    {
        $userId = $this->currentUserId();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response([
                'error' => 'Invalid notification ID.'
            ], 400);
        }

        try {
            $deleted = $this->model()->delete(
                (int) $id,
                $userId
            );

            if (!$deleted) {
                json_response([
                    'error' => 'Notification not found.'
                ], 404);
            }

            json_response([
                'message' => 'Notification deleted successfully.'
            ]);

        } catch (Throwable $error) {
            error_log('Notification deletion failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to delete notification.'
            ], 500);
        }
    }
}
