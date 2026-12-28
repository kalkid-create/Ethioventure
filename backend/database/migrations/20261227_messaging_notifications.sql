-- ETHIO VENTURE
-- Messaging, connection requests and notifications
-- Target: MariaDB 10.4.32
-- Run once, after backing up the database.

USE ethio_venture;

-- 1. Connection request fields and statuses

UPDATE matches
SET status = 'suggested'
WHERE status IS NULL;

ALTER TABLE matches
    MODIFY status ENUM(
        'suggested',
        'connection_requested',
        'connected',
        'accepted',
        'declined'
    ) NOT NULL DEFAULT 'suggested',

    ADD COLUMN connection_request_message TEXT NULL
        AFTER status,

    ADD COLUMN connection_requested_by_user_id BIGINT UNSIGNED NULL
        AFTER connection_request_message,

    ADD COLUMN connection_requested_at DATETIME NULL
        AFTER connection_requested_by_user_id,

    ADD COLUMN connection_responded_at DATETIME NULL
        AFTER connection_requested_at,

    ADD KEY idx_matches_request_status
        (status, connection_requested_at),

    ADD KEY idx_matches_requester
        (connection_requested_by_user_id),

    ADD CONSTRAINT fk_matches_requester_user
        FOREIGN KEY (connection_requested_by_user_id)
        REFERENCES users(id)
        ON DELETE SET NULL;


-- 2. Conversation update tracking and uniqueness

ALTER TABLE conversations
    ADD COLUMN updated_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
        AFTER created_at,

    ADD UNIQUE KEY uq_conversations_match (match_id);


-- 3. Message recipients and read tracking

ALTER TABLE messages
    ADD COLUMN recipient_id BIGINT UNSIGNED NULL
        AFTER sender_id,

    ADD COLUMN read_at DATETIME NULL
        AFTER created_at,

    ADD KEY idx_messages_recipient_read
        (recipient_id, read_at),

    ADD KEY idx_messages_conversation_created
        (conversation_id, created_at);


-- Backfill recipients using the startup and investor
-- associated with each conversation's match.

UPDATE messages AS msg
INNER JOIN conversations AS c
    ON c.id = msg.conversation_id
INNER JOIN matches AS m
    ON m.id = c.match_id
INNER JOIN startups AS s
    ON s.id = m.startup_id
INNER JOIN investors AS i
    ON i.id = m.investor_id

SET msg.recipient_id = CASE
    WHEN msg.sender_id = s.user_id THEN i.user_id
    WHEN msg.sender_id = i.user_id THEN s.user_id
    ELSE NULL
END

WHERE msg.recipient_id IS NULL;


-- Verify this returns zero before continuing.

SELECT COUNT(*) AS messages_without_valid_recipient
FROM messages
WHERE recipient_id IS NULL
   OR recipient_id = sender_id;


-- 4. Require valid message recipients

ALTER TABLE messages
    MODIFY recipient_id BIGINT UNSIGNED NOT NULL,

    ADD CONSTRAINT fk_messages_recipient_user
        FOREIGN KEY (recipient_id)
        REFERENCES users(id)
        ON DELETE CASCADE;


-- 5. Notification metadata and read tracking

ALTER TABLE notifications
    ADD COLUMN notification_type VARCHAR(32) NOT NULL
        DEFAULT 'general'
        AFTER body,

    ADD COLUMN related_type VARCHAR(32) NULL
        AFTER notification_type,

    ADD COLUMN related_id BIGINT UNSIGNED NULL
        AFTER related_type,

    ADD COLUMN action_url VARCHAR(500) NULL
        AFTER related_id,

    ADD COLUMN read_at DATETIME NULL
        AFTER is_read,

    ADD KEY idx_notifications_user_read_created
        (user_id, is_read, created_at);