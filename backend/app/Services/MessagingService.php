
<?php

require_once __DIR__ . '/../Models/Conversation.php';
require_once __DIR__ . '/../Models/Message.php';
require_once __DIR__ . '/NotificationService.php';

class MessagingService
{
    private Conversation $conversationModel;
    private Message $messageModel;
    private NotificationService $notificationService;

    public function __construct()
    {
        $this->conversationModel = new Conversation();
        $this->messageModel = new Message();
        $this->notificationService = new NotificationService();
    }
    /**
     * Get all conversations belonging to a user.
     */
    public function getConversations(int $userId): array
    {
        return $this->conversationModel->forUser($userId);
    }

    /**
     * Get one conversation after verifying ownership.
     */
    public function getConversation(
        int $conversationId,
        int $userId
    ): array {
        $conversation = $this->conversationModel->findForUser(
            $conversationId,
            $userId
        );

        if (!$conversation) {
            throw new RuntimeException(
                'Conversation not found or access denied.'
            );
        }

        return $conversation;
    }

    /**
     * Send a message and notify the recipient.
     */
    public function sendMessage(
        int $conversationId,
        int $senderId,
        string $body
    ): array {
        $sender = db()->prepare(
            'SELECT role, verification_status FROM users
             WHERE id = ? LIMIT 1'
        );
        $sender->execute([$senderId]);
        $senderRecord = $sender->fetch();
        if (!$senderRecord ||
            !in_array($senderRecord['role'], ['startup', 'investor'], true) ||
            $senderRecord['verification_status'] !== 'APPROVED') {
            throw new RuntimeException('Only approved users can send messages.');
        }

        // Verify the conversation before sending.
        $conversation = $this->getConversation(
            $conversationId,
            $senderId
        );

        $messageId = $this->messageModel->send(
            $conversationId,
            $senderId,
            $body
        );

        $recipientId = (
            (int) $conversation['startup_user_id'] === $senderId
        )
            ? (int) $conversation['investor_user_id']
            : (int) $conversation['startup_user_id'];

        // Obtain the sender's display name.
        $statement = db()->prepare(
            "SELECT name FROM users WHERE id = ? LIMIT 1"
        );

        $statement->execute([$senderId]);

        $senderName = $statement->fetchColumn() ?: 'A user';

        // Notify the recipient.
        $this->notificationService->newMessage(
            $recipientId,
            $conversationId,
            (string) $senderName
        );

        return [
            'id' => $messageId,
            'conversation_id' => $conversationId,
            'sender_id' => $senderId,
            'recipient_id' => $recipientId,
            'body' => trim($body)
        ];
    }

    /**
     * Retrieve messages from a conversation.
     */
    public function getMessages(
        int $conversationId,
        int $userId,
        int $limit = 50,
        int $offset = 0
    ): array {
        $this->getConversation($conversationId, $userId);

        return $this->messageModel->forConversation(
            $conversationId,
            $userId,
            $limit,
            $offset
        );
    }

    /**
     * Mark received messages as read.
     */
    public function markAsRead(
        int $conversationId,
        int $userId
    ): int {
        $this->getConversation($conversationId, $userId);

        return $this->messageModel->markConversationAsRead(
            $conversationId,
            $userId
        );
    }

    /**
     * Get the unread message count.
     */
    public function unreadCount(int $userId): int
    {
        return $this->messageModel->unreadCount($userId);
    }

    /**
     * Create a conversation after an accepted connection.
     */
    public function createConversation(int $matchId): int
    {
        return $this->conversationModel->createForAcceptedMatch(
            $matchId
        );
    }
}

