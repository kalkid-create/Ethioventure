<?php

require_once __DIR__ . '/AuthMiddleware.php';

class StartupMiddleware
{
    public static function check(): void
    {
        AuthMiddleware::requireRole('startup');
    }
}
