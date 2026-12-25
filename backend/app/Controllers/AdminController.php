<?php

require_once __DIR__ . '/../Middleware/AdminMiddleware.php';

class AdminController
{
    public function users(): void
    {
        AdminMiddleware::check();

        json_response(['items' => []]);
    }

    public function reports(): void
    {
        AdminMiddleware::check();

        json_response(['items' => []]);
    }
}
