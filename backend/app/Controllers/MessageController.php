<?php

require_once __DIR__ . '/../Middleware/AuthMiddleware.php';

class MessageController
{
    public function conversations(): void
    {
        AuthMiddleware::check();

        json_response(['items' => []]);
    }

    public function send(): void
    {
        AuthMiddleware::check();

        json_response(['message' => 'Message accepted']);
    }
}
