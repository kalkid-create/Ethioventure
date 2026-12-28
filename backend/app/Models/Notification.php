
<?php

class Notification
{
    /**
     * Create a notification for a user.
     */
    public function create(
        int $userId,
        string $title,
        string $body,
        string $type = 'general',
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?string $actionUrl = null
    ): int {
        $title = trim($title);
        $body = trim($body);
        $type = trim($type);

        if ($title === '' || $body === '') {
            throw new InvalidArgumentException(
                'Notification title and body are required.'
            );
        }

        if (mb_strlen($title) > 180) {
            throw new InvalidArgumentException(
                'Notification title is too long.'
            );
        }

        if (mb_strlen($type) > 32) {
            throw new InvalidArgumentException(
                'Notification type is too long.'
            );
        }

        if ($actionUrl !== null && mb_strlen($actionUrl) > 500) {
            throw new InvalidArgumentException(
                'Notification action URL is too long.'
            );
        }

        $statement = db()->prepare(
            "INSERT INTO notifications (
                user_id,
                title,
                body,
                notification_type,
                related_type,
                related_id,
                action_url,
                is_read,
                read_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 0, NULL)"
        );

        $statement->execute([
            $userId,
            $title,
            $body,
            $type,
            $relatedType,
            $relatedId,
            $actionUrl
        ]);

        return (int) db()->lastInsertId();
    }

    /**
     * Get notifications belonging to one user.
     */
    public function forUser(
        int $userId,
        int $limit = 30,
        int $offset = 0
    ): array {
        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);

        $statement = db()->prepare(
            "SELECT
                id,
                user_id,
                title,
                body,
                notification_type,
                related_type,
                related_id,
                action_url,
                is_read,
                read_at,
                created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC, id DESC
             LIMIT {$limit} OFFSET {$offset}"
        );

        $statement->execute([$userId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mark one notification as read.
     * Ownership is enforced using user_id.
     */
    public function markAsRead(
        int $notificationId,
        int $userId
    ): bool {
        $statement = db()->prepare(
            "UPDATE notifications
             SET is_read = 1,
                 read_at = CURRENT_TIMESTAMP
             WHERE id = ?
               AND user_id = ?
               AND is_read = 0"
        );

        $statement->execute([
            $notificationId,
            $userId
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * Mark all notifications belonging to a user as read.
     */
    public function markAllAsRead(int $userId): int
    {
        $statement = db()->prepare(
            "UPDATE notifications
             SET is_read = 1,
                 read_at = CURRENT_TIMESTAMP
             WHERE user_id = ?
               AND is_read = 0"
        );

        $statement->execute([$userId]);

        return $statement->rowCount();
    }

    /**
     * Mark one notification as unread.
     */
    public function markAsUnread(
        int $notificationId,
        int $userId
    ): bool {
        $statement = db()->prepare(
            "UPDATE notifications
             SET is_read = 0,
                 read_at = NULL
             WHERE id = ?
               AND user_id = ?"
        );

        $statement->execute([
            $notificationId,
            $userId
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * Count unread notifications for a user.
     */
    public function unreadCount(int $userId): int
    {
        $statement = db()->prepare(
            "SELECT COUNT(*)
             FROM notifications
             WHERE user_id = ?
               AND is_read = 0"
        );

        $statement->execute([$userId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Delete one notification belonging to a user.
     */
    public function delete(
        int $notificationId,
        int $userId
    ): bool {
        $statement = db()->prepare(
            "DELETE FROM notifications
             WHERE id = ?
               AND user_id = ?"
        );

        $statement->execute([
            $notificationId,
            $userId
        ]);

        return $statement->rowCount() > 0;
    }
}

