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
        AuthMiddleware::requireApproved();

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
        AuthMiddleware::requireApproved();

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
        AuthMiddleware::requireApproved();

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

    public function requestConnection(string $id): void
    {
        AuthMiddleware::requireRole('startup');
        AuthMiddleware::requireApproved();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Match not found'], 404);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            json_response(['error' => 'Request body must be a JSON object'], 400);
        }
        $message = $input['message'] ?? $input['introductory_message'] ?? null;
        if (!is_string($message)) {
            json_response(['error' => 'An introductory message is required'], 422);
        }

        try {
            $result = (new MatchingService())->requestConnection(
                (int) $id,
                (int) AuthMiddleware::userId(),
                $message
            );
            json_response([
                'message' => 'Connection request sent.',
                'item' => $result,
            ]);
        } catch (InvalidArgumentException $error) {
            json_response(['error' => $error->getMessage()], 422);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 409);
        } catch (PDOException $error) {
            error_log('Connection request failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to send connection request'], 500);
        }
    }

    public function acceptConnection(string $id): void
    {
        AuthMiddleware::requireRole('investor');
        AuthMiddleware::requireApproved();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Match not found'], 404);
        }

        try {
            $result = (new MatchingService())->acceptConnection(
                (int) $id,
                (int) AuthMiddleware::userId()
            );
            json_response([
                'message' => 'Connection request accepted.',
                'item' => $result,
            ]);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 409);
        } catch (PDOException $error) {
            error_log('Connection acceptance failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to accept connection request'], 500);
        }
    }

    public function declineConnection(string $id): void
    {
        AuthMiddleware::requireRole('investor');
        AuthMiddleware::requireApproved();
        if (!ctype_digit($id) || (int) $id < 1) {
            json_response(['error' => 'Match not found'], 404);
        }

        try {
            $result = (new MatchingService())->declineConnection(
                (int) $id,
                (int) AuthMiddleware::userId()
            );
            json_response([
                'message' => 'Connection request declined.',
                'item' => $result,
            ]);
        } catch (RuntimeException $error) {
            json_response(['error' => $error->getMessage()], 409);
        } catch (PDOException $error) {
            error_log('Connection decline failed: ' . $error->getMessage());
            json_response(['error' => 'Unable to decline connection request'], 500);
        }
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
