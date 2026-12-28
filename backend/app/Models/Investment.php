<?php

class Investment
{
    public function createForInvestor(
        int $investorId,
        int $startupId,
        float $amount,
        string $status = 'pending'
    ): int {
        $statement = db()->prepare(
            'INSERT INTO investments
             (investor_id, startup_id, amount, status)
             VALUES (?, ?, ?, ?)'
        );
        $statement->execute([
            $investorId,
            $startupId,
            number_format($amount, 2, '.', ''),
            $status,
        ]);
        return (int) db()->lastInsertId();
    }

    public function forAdmin(): array
    {
        return db()->query(
            'SELECT inv.id, inv.amount, inv.status, inv.created_at,
                    i.id AS investor_id, i.name AS investor_name,
                    s.id AS startup_id, s.name AS startup_name
             FROM investments inv
             INNER JOIN investors i ON i.id = inv.investor_id
             INNER JOIN startups s ON s.id = inv.startup_id
             ORDER BY inv.created_at DESC, inv.id DESC'
        )->fetchAll();
    }
}
