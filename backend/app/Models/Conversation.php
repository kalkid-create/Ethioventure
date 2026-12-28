
<?php

class Conversation
{
    /**
     * Create a conversation for an accepted connection.
     * Requires the migration's unique index on conversations.match_id.
     */
    public function createForAcceptedMatch(int $matchId): int
    {
        $pdo = db();

        $statement = $pdo->prepare(
            "SELECT
                m.id,
                m.status,
                s.user_id AS startup_user_id,
                i.user_id AS investor_user_id
             FROM matches m
             INNER JOIN startups s ON s.id = m.startup_id
             INNER JOIN investors i ON i.id = m.investor_id
             WHERE m.id = ?
             LIMIT 1"
        );
        $statement->execute([$matchId]);
        $match = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$match) {
            throw new RuntimeException('Connection not found.');
        }

        if (!in_array($match['status'], ['accepted', 'connected'], true)) {
            throw new RuntimeException(
                'The connection must be accepted before messaging.'
            );
        }

        $insert = $pdo->prepare(
            "INSERT INTO conversations (match_id)
             VALUES (?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)"
        );
        $insert->execute([$matchId]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Check whether a user belongs to a conversation.
     */
    public function isParticipant(int $conversationId, int $userId): bool
    {
        $statement = db()->prepare(
            "SELECT c.id
             FROM conversations c
             INNER JOIN matches m ON m.id = c.match_id
             INNER JOIN startups s ON s.id = m.startup_id
             INNER JOIN investors i ON i.id = m.investor_id
             WHERE c.id = ?
               AND m.status IN ('accepted', 'connected')
               AND (s.user_id = ? OR i.user_id = ?)
             LIMIT 1"
        );

        $statement->execute([
            $conversationId,
            $userId,
            $userId
        ]);

        return (bool) $statement->fetchColumn();
    }

    /**
     * List conversations belonging to the logged-in user.
     */
    public function forUser(int $userId): array
    {
        $statement = db()->prepare(
            "SELECT
                c.id,
                c.match_id,
                c.created_at,
                c.updated_at,
                m.status AS connection_status,
                s.user_id AS startup_user_id,
                s.name AS startup_name,
                i.user_id AS investor_user_id,
                i.name AS investor_name,
                (
                    SELECT msg.body
                    FROM messages msg
                    WHERE msg.conversation_id = c.id
                    ORDER BY msg.created_at DESC, msg.id DESC
                    LIMIT 1
                ) AS last_message,
                (
                    SELECT msg.created_at
                    FROM messages msg
                    WHERE msg.conversation_id = c.id
                    ORDER BY msg.created_at DESC, msg.id DESC
                    LIMIT 1
                ) AS last_message_at,
                (
                    SELECT COUNT(*)
                    FROM messages unread
                    WHERE unread.conversation_id = c.id
                      AND unread.recipient_id = ?
                      AND unread.read_at IS NULL
                ) AS unread_count
             FROM conversations c
             INNER JOIN matches m ON m.id = c.match_id
             INNER JOIN startups s ON s.id = m.startup_id
             INNER JOIN investors i ON i.id = m.investor_id
             WHERE m.status IN ('accepted', 'connected')
               AND (s.user_id = ? OR i.user_id = ?)
             ORDER BY COALESCE(
                c.updated_at,
                c.created_at
             ) DESC, c.id DESC"
        );

        $statement->execute([
            $userId,
            $userId,
            $userId
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find one conversation only if the user is a participant.
     */
    public function findForUser(
        int $conversationId,
        int $userId
    ): ?array {
        $statement = db()->prepare(
            "SELECT
                c.id,
                c.match_id,
                c.created_at,
                c.updated_at,
                m.status AS connection_status,
                s.user_id AS startup_user_id,
                s.name AS startup_name,
                i.user_id AS investor_user_id,
                i.name AS investor_name
             FROM conversations c
             INNER JOIN matches m ON m.id = c.match_id
             INNER JOIN startups s ON s.id = m.startup_id
             INNER JOIN investors i ON i.id = m.investor_id
             WHERE c.id = ?
               AND m.status IN ('accepted', 'connected')
               AND (s.user_id = ? OR i.user_id = ?)
             LIMIT 1"
        );

        $statement->execute([
            $conversationId,
            $userId,
            $userId
        ]);

        $conversation = $statement->fetch(PDO::FETCH_ASSOC);

        return $conversation ?: null;
    }
}
