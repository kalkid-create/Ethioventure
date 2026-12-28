
<?php

class Message
{
    /**
     * Send a private message inside an accepted conversation.
     */
    public function send(
        int $conversationId,
        int $senderId,
        string $body
    ): int {
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Message cannot be empty.');
        }

        if (mb_strlen($body) > 10000) {
            throw new InvalidArgumentException(
                'Message cannot exceed 10,000 characters.'
            );
        }

        $pdo = db();

        $pdo->beginTransaction();

        try {
            // Lock and verify the conversation and its participants.
            $statement = $pdo->prepare(
                "SELECT
                    c.id,
                    s.user_id AS startup_user_id,
                    i.user_id AS investor_user_id
                 FROM conversations c
                 INNER JOIN matches m ON m.id = c.match_id
                 INNER JOIN startups s ON s.id = m.startup_id
                 INNER JOIN investors i ON i.id = m.investor_id
                 WHERE c.id = ?
                   AND m.status IN ('accepted', 'connected')
                 FOR UPDATE"
            );

            $statement->execute([$conversationId]);
            $conversation = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$conversation) {
                throw new RuntimeException(
                    'Conversation not found or connection not accepted.'
                );
            }

            $startupId = (int) $conversation['startup_user_id'];
            $investorId = (int) $conversation['investor_user_id'];

            if ($senderId === $startupId) {
                $recipientId = $investorId;
            } elseif ($senderId === $investorId) {
                $recipientId = $startupId;
            } else {
                throw new RuntimeException(
                    'You are not a participant in this conversation.'
                );
            }

            // Store the message with its recipient.
            $insert = $pdo->prepare(
                "INSERT INTO messages (
                    conversation_id,
                    sender_id,
                    recipient_id,
                    body
                ) VALUES (?, ?, ?, ?)"
            );

            $insert->execute([
                $conversationId,
                $senderId,
                $recipientId,
                $body
            ]);

            $messageId = (int) $pdo->lastInsertId();

            // Update conversation activity.
            $update = $pdo->prepare(
                "UPDATE conversations
                 SET updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?"
            );

            $update->execute([$conversationId]);

            $pdo->commit();

            return $messageId;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Retrieve message history for a participant.
     */
    public function forConversation(
        int $conversationId,
        int $userId,
        int $limit = 50,
        int $offset = 0
    ): array {
        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);

        $statement = db()->prepare(
            "SELECT
                msg.id,
                msg.conversation_id,
                msg.sender_id,
                msg.recipient_id,
                msg.body,
                msg.created_at,
                msg.read_at
             FROM messages msg
             INNER JOIN conversations c
                ON c.id = msg.conversation_id
             INNER JOIN matches m
                ON m.id = c.match_id
             INNER JOIN startups s
                ON s.id = m.startup_id
             INNER JOIN investors i
                ON i.id = m.investor_id
             WHERE c.id = ?
               AND m.status IN ('accepted', 'connected')
               AND (s.user_id = ? OR i.user_id = ?)
             ORDER BY msg.created_at DESC, msg.id DESC
             LIMIT {$limit} OFFSET {$offset}"
        );

        $statement->execute([
            $conversationId,
            $userId,
            $userId
        ]);

        // Return oldest-first for chat display.
        return array_reverse(
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * Mark received messages as read.
     */
    public function markConversationAsRead(
        int $conversationId,
        int $userId
    ): int {
        $statement = db()->prepare(
            "UPDATE messages msg
             INNER JOIN conversations c
                ON c.id = msg.conversation_id
             INNER JOIN matches m
                ON m.id = c.match_id
             INNER JOIN startups s
                ON s.id = m.startup_id
             INNER JOIN investors i
                ON i.id = m.investor_id
             SET msg.read_at = CURRENT_TIMESTAMP
             WHERE msg.conversation_id = ?
               AND msg.recipient_id = ?
               AND msg.read_at IS NULL
               AND m.status IN ('accepted', 'connected')
               AND (s.user_id = ? OR i.user_id = ?)"
        );

        $statement->execute([
            $conversationId,
            $userId,
            $userId,
            $userId
        ]);

        return $statement->rowCount();
    }

    /**
     * Count unread messages for one user.
     */
    public function unreadCount(int $userId): int
    {
        $statement = db()->prepare(
            "SELECT COUNT(*)
             FROM messages msg
             INNER JOIN conversations c
                ON c.id = msg.conversation_id
             INNER JOIN matches m
                ON m.id = c.match_id
             INNER JOIN startups s
                ON s.id = m.startup_id
             INNER JOIN investors i
                ON i.id = m.investor_id
             WHERE msg.recipient_id = ?
               AND msg.read_at IS NULL
               AND m.status IN ('accepted', 'connected')
               AND (s.user_id = ? OR i.user_id = ?)"
        );

        $statement->execute([
            $userId,
            $userId,
            $userId
        ]);

        return (int) $statement->fetchColumn();
    }
}
