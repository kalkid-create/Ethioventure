<?php

require_once __DIR__ . '/AuthMiddleware.php';

class AdminMiddleware
{
    public static function check(): void
    {
        AuthMiddleware::requireRole('admin');
    }
}
