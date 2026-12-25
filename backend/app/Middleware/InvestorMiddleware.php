<?php

require_once __DIR__ . '/AuthMiddleware.php';

class InvestorMiddleware
{
    public static function check(): void
    {
        AuthMiddleware::requireRole('investor');
    }
}
