<?php

require_once __DIR__ . '/../Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../Models/Match.php';
require_once __DIR__ . '/../Services/MatchingService.php';

class MatchingController
{
    public function index(): void
    {
        AuthMiddleware::check();

        $userId = (int) AuthMiddleware::userId();
        $role = AuthMiddleware::role();
        if ($role === 'admin') {
            try {
                $items = (new MatchEntity())->forAdmin();
            } catch (PDOException $error) {
                error_log('Admin match listing failed: ' . $error->getMessage());
                json_response(['error' => 'Unable to load matches'], 503);
            }
            json_response(['items' => $items]);
        }
        if (!in_array($role, ['startup', 'investor'], true)) {
            json_response(['error' => 'Forbidden'], 403);
        }

        try {
            $this->refreshForRole($role, $userId);
            $matches = new MatchEntity();
            $items = $role === 'investor'
                ? $matches->forInvestor($userId)
                : $matches->forStartup($userId);
        } catch (PDOException $error) {
            error_log('Match refresh failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to load matches'], 503);
        }

        json_response(['items' => $items]);
    }

    public function show(string $id): void
    {
        AuthMiddleware::check();

        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Match not found'], 404);
        }

        $userId = (int) AuthMiddleware::userId();
        $role = AuthMiddleware::role();
        if ($role === 'admin') {
            try {
                $match = (new MatchEntity())->findForAdmin((int) $id);
            } catch (PDOException $error) {
                error_log('Admin match detail lookup failed: ' . $error->getMessage());
                json_response(['error' => 'Unable to load match details'], 503);
            }
            if ($match === null) {
                json_response(['error' => 'Match not found'], 404);
            }
            json_response(['item' => $match]);
        }
        if (!in_array($role, ['startup', 'investor'], true)) {
            json_response(['error' => 'Forbidden'], 403);
        }

        try {
            $matches = new MatchEntity();
            $match = $role === 'investor'
                ? $matches->findForInvestor($userId, (int) $id)
                : $matches->findForStartup($userId, (int) $id);
        } catch (PDOException $error) {
            error_log('Match detail lookup failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to load match details'], 503);
        }

        if ($match === null) {
            json_response(['error' => 'Match not found'], 404);
        }

        json_response(['item' => $match]);
    }

    public function refresh(): void
    {
        AuthMiddleware::check();
        $userId = (int) AuthMiddleware::userId();
        $role = AuthMiddleware::role();
        if (!in_array($role, ['startup', 'investor'], true)) {
            json_response(['error' => 'Forbidden'], 403);
        }

        try {
            $processed = $this->refreshForRole($role, $userId);
            $matches = new MatchEntity();
            $items = $role === 'investor'
                ? $matches->forInvestor($userId)
                : $matches->forStartup($userId);
        } catch (PDOException $error) {
            error_log('Match refresh failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to refresh matches'], 503);
        }

        json_response([
            'message' => 'Compatibility scores refreshed.',
            'matches_processed' => $processed,
            'items' => $items,
        ]);
    }

    private function refreshForRole(?string $role, int $userId): int
    {
        $service = new MatchingService();
        if ($role === 'investor') {
            return $service->refreshForInvestorUser($userId);
        }
        if ($role === 'startup') {
            return $service->refreshForStartupUser($userId);
        }

        json_response(['error' => 'Forbidden'], 403);
    }
}
