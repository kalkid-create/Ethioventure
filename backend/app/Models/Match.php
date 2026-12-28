<?php

class MatchEntity
{
    private const SELECT = '
        SELECT
            m.id,
            m.startup_id,
            m.investor_id,
            m.score,
            m.industry_score,
            m.stage_score,
            m.investment_score,
            m.location_score,
            m.reasons,
            m.status,
            m.connection_request_message,
            m.connection_requested_by_user_id,
            m.connection_requested_at,
            m.connection_responded_at,
            m.created_at,
            m.updated_at,
            s.name AS startup_name,
            s.industry_id,
            industries.name AS industry,
            s.description AS startup_description,
            s.funding_needed AS funding_goal,
            s.stage AS funding_stage,
            s.location,
            i.name AS investor_name,
            i.firm,
            i.investor_type,
            i.location AS investor_location,
            i.investment_interests,
            i.investment_range_min,
            i.investment_range_max
        FROM matches m
        INNER JOIN startups s ON s.id = m.startup_id
        INNER JOIN users startup_users
            ON startup_users.id = s.user_id
            AND startup_users.role = \'startup\'
            AND startup_users.status = \'active\'
        LEFT JOIN industries ON industries.id = s.industry_id
        INNER JOIN investors i ON i.id = m.investor_id
        INNER JOIN users investor_users
            ON investor_users.id = i.user_id
            AND investor_users.role = \'investor\'
            AND investor_users.status = \'active\'
    ';

    public function upsertBatch(array $matches): int
    {
        $processed = 0;

        foreach (array_chunk($matches, 250) as $batch) {
            $rowPlaceholders = [];
            $values = [];

            foreach ($batch as $match) {
                $rowPlaceholders[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?)';
                array_push(
                    $values,
                    $match['startup_id'],
                    $match['investor_id'],
                    $match['score'],
                    $match['industry_score'],
                    $match['stage_score'],
                    $match['investment_score'],
                    $match['location_score'],
                    json_encode($match['reasons'], JSON_THROW_ON_ERROR),
                    'suggested'
                );
            }

            $sql = '
                INSERT INTO matches (
                    startup_id,
                    investor_id,
                    score,
                    industry_score,
                    stage_score,
                    investment_score,
                    location_score,
                    reasons,
                    status
                ) VALUES ' . implode(', ', $rowPlaceholders) . '
                ON DUPLICATE KEY UPDATE
                    score = VALUES(score),
                    industry_score = VALUES(industry_score),
                    stage_score = VALUES(stage_score),
                    investment_score = VALUES(investment_score),
                    location_score = VALUES(location_score),
                    reasons = VALUES(reasons),
                    updated_at = CURRENT_TIMESTAMP';

            $statement = db()->prepare($sql);
            $statement->execute($values);
            $processed += count($batch);
        }

        return $processed;
    }

    public function forInvestor(int $userId): array
    {
        return $this->fetchForUser('investor', $userId);
    }

    public function forStartup(int $userId): array
    {
        return $this->fetchForUser('startup', $userId);
    }

    public function forAdmin(): array
    {
        $statement = db()->query(
            self::SELECT . ' ORDER BY m.score DESC, m.updated_at DESC, m.id DESC'
        );

        return array_map(
            static function (array $row): array {
                return self::hydrate($row, 'admin');
            },
            $statement->fetchAll()
        );
    }

    public function findForInvestor(int $userId, int $matchId): ?array
    {
        return $this->fetchOneForUser('investor', $userId, $matchId);
    }

    public function findForStartup(int $userId, int $matchId): ?array
    {
        return $this->fetchOneForUser('startup', $userId, $matchId);
    }

    public function findForAdmin(int $matchId): ?array
    {
        $statement = db()->prepare(
            self::SELECT . ' WHERE m.id = ? LIMIT 1'
        );
        $statement->execute([$matchId]);
        $match = $statement->fetch();

        return $match ? self::hydrate($match, 'admin') : null;
    }

    private function fetchForUser(string $role, int $userId): array
    {
        $ownerCondition = $this->ownerCondition($role);
        $statement = db()->prepare(
            self::SELECT . ' WHERE ' . $ownerCondition . '
             ORDER BY m.score DESC, m.updated_at DESC, m.id DESC'
        );
        $statement->execute([$userId]);

        return array_map(
            static function (array $row) use ($role): array {
                return self::hydrate($row, $role);
            },
            $statement->fetchAll()
        );
    }

    private function fetchOneForUser(
        string $role,
        int $userId,
        int $matchId
    ): ?array {
        $ownerCondition = $this->ownerCondition($role);
        $statement = db()->prepare(
            self::SELECT . ' WHERE ' . $ownerCondition . ' AND m.id = ? LIMIT 1'
        );
        $statement->execute([$userId, $matchId]);
        $match = $statement->fetch();

        return $match ? self::hydrate($match, $role) : null;
    }

    private function ownerCondition(string $role): string
    {
        if ($role === 'investor') {
            return 'i.user_id = ?';
        }
        if ($role === 'startup') {
            return 's.user_id = ?';
        }

        throw new InvalidArgumentException('Unsupported match owner role.');
    }

    private static function hydrate(array $match, string $role): array
    {
        $reasons = json_decode((string) ($match['reasons'] ?? ''), true);
        $match['reasons'] = is_array($reasons) ? $reasons : [];
        $match['reason'] = implode(' ', array_values($match['reasons']));
        $match['compatibility'] = [
            'industry' => (float) $match['industry_score'],
            'stage' => (float) $match['stage_score'],
            'investment' => (float) $match['investment_score'],
            'location' => (float) $match['location_score'],
        ];
        $match['industry_compatibility'] = $match['compatibility']['industry'];
        $match['funding_compatibility'] = (
            $match['compatibility']['stage'] +
            $match['compatibility']['investment']
        ) / 2;
        $match['location_compatibility'] = $match['compatibility']['location'];
        $match['counterparty_type'] = $role === 'investor'
            ? 'startup'
            : ($role === 'startup' ? 'investor' : 'admin');
        $match['startup'] = [
            'id' => (int) $match['startup_id'],
            'name' => $match['startup_name'],
            'industry' => $match['industry'],
            'description' => $match['startup_description'],
            'location' => $match['location'],
            'funding_stage' => $match['funding_stage'],
            'funding_goal' => $match['funding_goal'],
        ];
        $match['investor'] = [
            'id' => (int) $match['investor_id'],
            'name' => $match['investor_name'],
            'firm' => $match['firm'],
            'investor_type' => $match['investor_type'],
            'location' => $match['investor_location'],
            'interests' => $match['investment_interests'],
            'investment_capacity' => [
                'minimum' => $match['investment_range_min'],
                'maximum' => $match['investment_range_max'],
            ],
        ];

        return $match;
    }
}
