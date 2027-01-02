
<?php

class User
{
    public function updateStatusForAdmin(
        int $userId,
        string $status
    ): bool {
        if (!in_array($status, ['pending', 'active', 'suspended'], true)) {
            throw new InvalidArgumentException('Invalid account status.');
        }
        $statement = db()->prepare(
            'UPDATE users SET status = ? WHERE id = ?'
        );
        $statement->execute([$status, $userId]);
        return $statement->rowCount() > 0;
    }
    /**
     * Find a user by email.
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = db()->prepare(
            'SELECT * FROM users WHERE email = ? LIMIT 1'
        );

        $stmt->execute([$email]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Retrieve registered users for the admin dashboard.
     * Never return password hashes.
     */
    public function getAllForAdmin(): array
    {
        $stmt = db()->query(
            'SELECT id, name, email, role, status, verification_status,
                    verification_submitted_at, verification_reviewed_at,
                    verification_rejection_reason, created_at
             FROM users
             ORDER BY created_at DESC'
        );

        return $stmt->fetchAll();
    }

    /**
     * Retrieve the latest registered users.
     */
    public function getLatestForAdmin(int $limit = 5): array
    {
        $limit = max(1, min($limit, 50));

        $stmt = db()->query(
            "SELECT id, name, email, role, status, created_at
             FROM users
             ORDER BY created_at DESC
             LIMIT {$limit}"
        );

        return $stmt->fetchAll();
    }

    /**
     * Retrieve account statistics.
     */
    public function getAdminStatistics(): array
    {
        $stmt = db()->query(
            "SELECT
                COUNT(*) AS total_users,

                SUM(CASE WHEN role = 'startup'
                    THEN 1 ELSE 0 END) AS total_startups,

                SUM(CASE WHEN role = 'investor'
                    THEN 1 ELSE 0 END) AS total_investors,

                SUM(CASE WHEN role = 'startup'
                    AND verification_status = 'APPROVED'
                    THEN 1 ELSE 0 END) AS verified_startups,

                SUM(CASE WHEN role = 'startup'
                    AND verification_status = 'PENDING'
                    THEN 1 ELSE 0 END) AS pending_startups,

                SUM(CASE WHEN role = 'investor'
                    AND verification_status = 'APPROVED'
                    THEN 1 ELSE 0 END) AS verified_investors,

                SUM(CASE WHEN role = 'investor'
                    AND verification_status = 'PENDING'
                    THEN 1 ELSE 0 END) AS pending_investors

             FROM users"
        );

        $stats = $stmt->fetch() ?: [];
        $activity = db()->query(
            "SELECT
                (SELECT COUNT(*) FROM funding_requests) AS total_funding_requests,
                (SELECT COALESCE(SUM(amount), 0)
                    FROM funding_requests
                    WHERE status IN ('open', 'funded')) AS funding_requested,
                (SELECT COALESCE(SUM(amount), 0)
                    FROM investments
                    WHERE status IN ('approved', 'completed')) AS total_investments,
                (SELECT COUNT(*) FROM matches) AS total_matches,
                (SELECT COUNT(*) FROM matches
                    WHERE status IN ('accepted', 'connected')) AS successful_matches,
                (SELECT COUNT(*) FROM matches
                    WHERE status = 'connection_requested') AS pending_connections"
        )->fetch() ?: [];

        return array_merge($stats, $activity);
    }
}
