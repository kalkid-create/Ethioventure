<?php

class Startup
{
    private const PROFILE_SELECT = '
        SELECT
            s.id,
            s.user_id,
            s.name,
            s.industry_id,
            i.name AS industry,
            s.description,
            s.funding_needed,
            s.funding_needed AS funding_goal,
            s.stage,
            s.stage AS funding_stage,
            s.location,
            s.website,
            s.contact_email,
            s.contact_phone,
            s.founded_year,
            s.team_size,
            s.logo_path
        FROM startups s
        LEFT JOIN industries i ON i.id = s.industry_id
    ';

    public function all(): array
    {
        return db()->query(
            self::PROFILE_SELECT . ' ORDER BY s.id DESC'
        )->fetchAll();
    }

    public function search(array $filters): array
    {
        $sql = self::PROFILE_SELECT;
        $conditions = [];
        $values = [];

        if ($filters['search'] !== '') {
            $conditions[] = '(s.name LIKE ? OR s.description LIKE ? OR i.name LIKE ? OR s.location LIKE ?)';
            $term = '%' . $filters['search'] . '%';
            array_push($values, $term, $term, $term, $term);
        }
        if ($filters['industry'] !== '') {
            $conditions[] = 'i.name = ?';
            $values[] = $filters['industry'];
        }
        if ($filters['location'] !== '') {
            $conditions[] = 's.location LIKE ?';
            $values[] = '%' . $filters['location'] . '%';
        }
        if ($filters['stage'] !== '') {
            $conditions[] = 's.stage = ?';
            $values[] = $filters['stage'];
        }

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY s.id DESC';

        $statement = db()->prepare($sql);
        $statement->execute($values);

        return $statement->fetchAll();
    }

    public function findById(string $id): ?array
    {
        $statement = db()->prepare(
            self::PROFILE_SELECT . ' WHERE s.id = ? LIMIT 1'
        );
        $statement->execute([$id]);
        $profile = $statement->fetch();

        return $profile ?: null;
    }

    public function findByUserId(int $userId): ?array
    {
        $statement = db()->prepare(
            self::PROFILE_SELECT . ' WHERE s.user_id = ? LIMIT 1'
        );
        $statement->execute([$userId]);
        $profile = $statement->fetch();

        return $profile ?: null;
    }

    public function createProfile(int $userId, array $profile): int
    {
        $industryId = $this->resolveIndustryId($profile['industry']);
        $statement = db()->prepare(
            'INSERT INTO startups (
                user_id, name, industry_id, description, funding_needed,
                stage, location, website, contact_email, contact_phone,
                founded_year, team_size
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $userId,
            $profile['name'],
            $industryId,
            $profile['description'],
            $profile['funding_needed'],
            $profile['stage'],
            $profile['location'],
            $profile['website'],
            $profile['contact_email'],
            $profile['contact_phone'],
            $profile['founded_year'],
            $profile['team_size'],
        ]);

        return (int) db()->lastInsertId();
    }

    public function updateProfileForUser(int $userId, array $profile): bool
    {
        $industryId = $this->resolveIndustryId($profile['industry']);
        $statement = db()->prepare(
            'UPDATE startups
             SET name = ?, industry_id = ?, description = ?, funding_needed = ?,
                 stage = ?, location = ?, website = ?, contact_email = ?,
                 contact_phone = ?, founded_year = ?, team_size = ?
             WHERE user_id = ?'
        );

        return $statement->execute([
            $profile['name'],
            $industryId,
            $profile['description'],
            $profile['funding_needed'],
            $profile['stage'],
            $profile['location'],
            $profile['website'],
            $profile['contact_email'],
            $profile['contact_phone'],
            $profile['founded_year'],
            $profile['team_size'],
            $userId,
        ]);
    }

    public function updateLogoForUser(int $userId, string $filename): bool
    {
        $statement = db()->prepare(
            'UPDATE startups SET logo_path = ? WHERE user_id = ?'
        );

        return $statement->execute([$filename, $userId]);
    }

    public function fundingRequests(int $startupId): array
    {
        $statement = db()->prepare(
            'SELECT id, title, amount, description, status, created_at
             FROM funding_requests
             WHERE startup_id = ?
             ORDER BY created_at DESC, id DESC'
        );
        $statement->execute([$startupId]);

        return $statement->fetchAll();
    }

    private function resolveIndustryId(string $industry): int
    {
        $statement = db()->prepare(
            'INSERT INTO industries (name) VALUES (?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
        );
        $statement->execute([$industry]);

        return (int) db()->lastInsertId();
    }
}
