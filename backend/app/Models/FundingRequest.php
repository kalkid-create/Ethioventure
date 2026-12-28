<?php

class FundingRequest
{
    public function forStartup(int $startupId): array
    {
        $statement = db()->prepare(
            'SELECT id, startup_id, amount, title, description, status, created_at
             FROM funding_requests
             WHERE startup_id = ?
             ORDER BY created_at DESC, id DESC'
        );
        $statement->execute([$startupId]);
        return $statement->fetchAll();
    }

    public function openRequests(): array
    {
        return db()->query(
            "SELECT fr.id, fr.startup_id, fr.amount, fr.title,
                    fr.description, fr.status, fr.created_at,
                    s.name AS startup_name, s.location,
                    s.stage AS funding_stage,
                    industries.name AS industry
             FROM funding_requests fr
             INNER JOIN startups s ON s.id = fr.startup_id
             LEFT JOIN industries ON industries.id = s.industry_id
             WHERE fr.status = 'open'
             ORDER BY fr.created_at DESC, fr.id DESC"
        )->fetchAll();
    }

    public function createForStartup(
        int $startupId,
        float $amount,
        string $title,
        string $description,
        string $status
    ): int {
        $statement = db()->prepare(
            'INSERT INTO funding_requests
             (startup_id, amount, title, description, status)
             VALUES (?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $startupId,
            number_format($amount, 2, '.', ''),
            $title,
            $description,
            $status,
        ]);
        return (int) db()->lastInsertId();
    }

    public function updateForStartup(
        int $requestId,
        int $startupId,
        float $amount,
        string $title,
        string $description,
        string $status
    ): bool {
        $statement = db()->prepare(
            'UPDATE funding_requests
             SET amount = ?, title = ?, description = ?, status = ?
             WHERE id = ? AND startup_id = ?
               AND status IN (?, ?)'
        );
        $statement->execute([
            number_format($amount, 2, '.', ''),
            $title,
            $description,
            $status,
            $requestId,
            $startupId,
            'draft',
            'open',
        ]);
        return $statement->rowCount() > 0;
    }
}
