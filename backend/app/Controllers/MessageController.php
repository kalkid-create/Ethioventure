
<?php

require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Services/MessagingService.php';

class MessageController
{
    private function service(): MessagingService
    {
        return new MessagingService();
    }

    private function currentUserId(): int
    {
        AuthMiddleware::check();
        AuthMiddleware::requireApproved();

        return (int) AuthMiddleware::userId();
    }

    private function requestData(): array
    {
        $input = json_decode(file_get_contents('php://input'), true);

        if (!is_array($input)) {
            json_response([
                'error' => 'Request body must be a JSON object.'
            ], 400);
        }

        return $input;
    }

    /**
     * GET /api/conversations
     */
    public function conversations(): void
    {
        $userId = $this->currentUserId();

        try {
            $items = $this->service()->getConversations($userId);

            json_response(['items' => $items]);
        } catch (Throwable $error) {
            error_log('Conversation listing failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to load conversations.'
            ], 500);
        }
    }

    /**
     * GET /api/conversations/{id}
     */
    public function conversation(string $id): void
    {
        $userId = $this->currentUserId();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Invalid conversation ID.'], 400);
        }

        try {
            $item = $this->service()->getConversation(
                (int) $id,
                $userId
            );

            json_response(['item' => $item]);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 404);
        } catch (Throwable $error) {
            error_log('Conversation retrieval failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to load conversation.'
            ], 500);
        }
    }

    /**
     * GET /api/conversations/{id}/messages
     */
    public function messages(string $id): void
    {
        $userId = $this->currentUserId();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Invalid conversation ID.'], 400);
        }

        $limit = filter_var(
            $_GET['limit'] ?? 50,
            FILTER_VALIDATE_INT
        );

        $offset = filter_var(
            $_GET['offset'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if ($limit === false || $offset === false ||
            $limit < 1 || $offset < 0) {
            json_response(['error' => 'Invalid pagination values.'], 422);
        }

        try {
            $items = $this->service()->getMessages(
                (int) $id,
                $userId,
                $limit,
                $offset
            );

            json_response(['items' => $items]);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 404);
        } catch (Throwable $error) {
            error_log('Message history failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to load messages.'
            ], 500);
        }
    }

    /**
     * POST /api/messages
     *
     * JSON:
     * {
     *   "conversation_id": 1,
     *   "body": "Hello!"
     * }
     */
    public function send(): void
    {
        $userId = $this->currentUserId();
        $data = $this->requestData();

        $conversationId = filter_var(
            $data['conversation_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $body = $data['body'] ?? null;

        if ($conversationId === false ||
            $conversationId === null ||
            $conversationId < 1) {
            json_response([
                'error' => 'A valid conversation_id is required.'
            ], 422);
        }

        if (!is_string($body)) {
            json_response([
                'error' => 'Message body must be text.'
            ], 422);
        }

        try {
            $item = $this->service()->sendMessage(
                $conversationId,
                $userId,
                $body
            );

            json_response([
                'message' => 'Message sent successfully.',
                'item' => $item
            ], 201);
        } catch (InvalidArgumentException $error) {
            json_response(['error' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 403);
        } catch (Throwable $error) {
            error_log('Message sending failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to send message.'
            ], 500);
        }
    }

    /**
     * POST /api/conversations/{id}/read
     */
    public function markRead(string $id): void
    {
        $userId = $this->currentUserId();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Invalid conversation ID.'], 400);
        }

        try {
            $updated = $this->service()->markAsRead(
                (int) $id,
                $userId
            );

            json_response([
                'message' => 'Messages marked as read.',
                'updated_count' => $updated
            ]);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 404);
        } catch (Throwable $error) {
            error_log('Mark messages read failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to mark messages as read.'
            ], 500);
        }
    }

    /**
     * GET /api/messages/unread-count
     */
    public function unreadCount(): void
    {
        $userId = $this->currentUserId();

        try {
            $count = $this->service()->unreadCount($userId);

            json_response(['unread_count' => $count]);
        } catch (Throwable $error) {
            error_log('Unread count failed: ' . $error->getMessage());

            json_response([
                'error' => 'Unable to retrieve unread count.'
            ], 500);
        }
    }
}
