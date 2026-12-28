
<?php

require_once __DIR__ . '/../Models/Notification.php';

class NotificationService
{
    private Notification $notifications;

    public function __construct()
    {
        $this->notifications = new Notification();
    }

    /**
     * Send a general notification.
     */
    public function notify(
        int $userId,
        string $title,
        string $body,
        string $type = 'general',
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?string $actionUrl = null
    ): int {
        return $this->notifications->create(
            $userId,
            $title,
            $body,
            $type,
            $relatedType,
            $relatedId,
            $actionUrl
        );
    }

    /**
     * Notify an investor about a startup connection request.
     */
    public function connectionRequested(
        int $investorUserId,
        int $matchId,
        string $startupName
    ): int {
        return $this->notify(
            $investorUserId,
            'New connection request',
            $startupName . ' wants to connect with you.',
            'connection_request',
            'match',
            $matchId,
            '/pages/matching/index.html'
        );
    }

    /**
     * Notify a startup that its request was accepted.
     */
    public function connectionAccepted(
        int $startupUserId,
        int $matchId,
        string $investorName
    ): int {
        return $this->notify(
            $startupUserId,
            'Connection accepted',
            $investorName . ' accepted your connection request.',
            'connection_accepted',
            'match',
            $matchId,
            '/pages/messages/index.html'
        );
    }

    /**
     * Notify a startup that its request was declined.
     */
    public function connectionDeclined(
        int $startupUserId,
        int $matchId,
        string $investorName
    ): int {
        return $this->notify(
            $startupUserId,
            'Connection request declined',
            $investorName . ' declined your connection request.',
            'connection_declined',
            'match',
            $matchId,
            '/pages/matching/index.html'
        );
    }

    /**
     * Notify a recipient about a new message.
     */
    public function newMessage(
        int $recipientUserId,
        int $conversationId,
        string $senderName
    ): int {
        return $this->notify(
            $recipientUserId,
            'New message',
            'You received a new message from ' . $senderName . '.',
            'new_message',
            'conversation',
            $conversationId,
            '/pages/messages/conversation.html?id=' . $conversationId
        );
    }

    /**
     * Get notifications for a user.
     */
    public function getUserNotifications(
        int $userId,
        int $limit = 30,
        int $offset = 0
    ): array {
        return $this->notifications->forUser(
            $userId,
            $limit,
            $offset
        );
    }

    public function markAsRead(
        int $notificationId,
        int $userId
    ): bool {
        return $this->notifications->markAsRead(
            $notificationId,
            $userId
        );
    }

    public function markAllAsRead(int $userId): int
    {
        return $this->notifications->markAllAsRead($userId);
    }

    public function unreadCount(int $userId): int
    {
        return $this->notifications->unreadCount($userId);
    }

    public function delete(
        int $notificationId,
        int $userId
    ): bool {
        return $this->notifications->delete(
            $notificationId,
            $userId
        );
    }
}
