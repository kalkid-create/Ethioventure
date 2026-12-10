<?php
class MessageController {
    public function conversations(): void { json_response(['items' => []]); }
    public function send(): void { json_response(['message' => 'Message accepted']); }
}
