<?php

class Investor
{
    private const PROFILE_SELECT = '
        SELECT
            i.id,
            i.user_id,
            i.name,
            i.firm,
            i.investor_type,
            i.location,
            i.website,
            i.contact_phone,
            i.investment_interests,
            i.preferred_industries,
            i.preferred_stages,
            i.preferred_locations,
            i.investment_range_min,
            i.investment_range_max,
            i.description,
            i.profile_image_path,
            u.email
        FROM investors i
        INNER JOIN users u ON u.id = i.user_id
    ';

    private const INDUSTRIES = [
        'agriculture',
        'climate-energy',
        'education',
        'finance',
        'healthcare',
        'technology',
        'other',
    ];

    private const STAGES = [
        'idea',
        'pre-seed',
        'seed',
        'series-a',
        'growth',
    ];

    private const INVESTOR_TYPES = [
        'angel',
        'venture-capital',
        'private-equity',
        'impact',
        'corporate',
        'other',
    ];

    public static function validateProfile(array $input): array
    {
        $errors = [];
        $name = self::text($input['name'] ?? $input['fullName'] ?? null, 'name', $errors);
        $firm = self::text(
            $input['firm'] ?? $input['organization'] ?? '',
            'organization',
            $errors
        );
        $investorType = self::text(
            $input['investor_type'] ?? $input['investorType'] ?? '',
            'investor_type',
            $errors
        );
        $location = self::text($input['location'] ?? '', 'location', $errors);
        $website = self::text($input['website'] ?? '', 'website', $errors);
        $description = self::text(
            $input['description'] ?? $input['bio'] ?? '',
            'description',
            $errors
        );
        $phone = self::text(
            $input['contact_phone'] ?? $input['phone'] ?? '',
            'contact_phone',
            $errors
        );
        $interests = self::text(
            $input['investment_interests'] ?? $input['investmentInterests'] ?? '',
            'investment_interests',
            $errors
        );

        if (strlen($name) < 2 || strlen($name) > 180) {
            $errors['name'] = 'Name must be between 2 and 180 characters.';
        }
        if (strlen($firm) > 180) {
            $errors['organization'] = 'Organization must be 180 characters or fewer.';
        }
        if (!in_array($investorType, self::INVESTOR_TYPES, true)) {
            $errors['investor_type'] = 'Choose a supported investor type.';
        }
        if ($location === '' || strlen($location) > 120) {
            $errors['location'] = 'Location is required and must be 120 characters or fewer.';
        }
        if (strlen($website) > 255) {
            $errors['website'] = 'Website must be 255 characters or fewer.';
        } elseif ($website !== '') {
            $scheme = strtolower((string) parse_url($website, PHP_URL_SCHEME));
            if (!filter_var($website, FILTER_VALIDATE_URL) ||
                !in_array($scheme, ['http', 'https'], true)) {
                $errors['website'] = 'Enter a valid HTTP or HTTPS website URL.';
            }
        }
        if (strlen($description) > 2000) {
            $errors['description'] = 'Biography must be 2000 characters or fewer.';
        }
        if (strlen($phone) > 40 ||
            ($phone !== '' &&
                (!preg_match('/^[+0-9().\-\s]{7,40}$/', $phone) ||
                    strlen(preg_replace('/\D/', '', $phone)) < 7))) {
            $errors['contact_phone'] = 'Enter a valid phone number.';
        }
        if (strlen($interests) > 1200) {
            $errors['investment_interests'] = 'Investment interests must be 1200 characters or fewer.';
        }

        $industries = self::stringList(
            $input['preferred_industries'] ??
                $input['investmentFocus'] ??
                $input['industry'] ??
                [],
            'preferred_industries',
            self::INDUSTRIES,
            7,
            $errors
        );
        $stages = self::stringList(
            $input['preferred_stages'] ??
                $input['investment_stage'] ??
                [],
            'preferred_stages',
            self::STAGES,
            5,
            $errors
        );
        $locations = self::stringList(
            $input['preferred_locations'] ?? [],
            'preferred_locations',
            null,
            10,
            $errors
        );
        if ($industries === []) {
            $errors['preferred_industries'] = 'Choose at least one preferred industry.';
        }

        $minimum = $input['investment_range_min'] ??
            $input['min_investment'] ??
            $input['minInvestment'] ??
            null;
        $maximum = $input['investment_range_max'] ??
            $input['max_investment'] ??
            $input['maxInvestment'] ??
            null;

        if ($minimum === null && isset($input['investmentRange'])) {
            [$minimum, $maximum] = self::registrationRange(
                $input['investmentRange'],
                $errors
            );
        }

        $minimum = self::amount($minimum ?? '0', 'investment_range_min', $errors);
        $maximum = self::amount($maximum ?? '', 'investment_range_max', $errors, true);
        if ($minimum !== null && $maximum !== null &&
            (float) $maximum < (float) $minimum) {
            $errors['investment_range_max'] = 'Maximum investment must be at least the minimum.';
        }
        if ($minimum !== null && $maximum !== null &&
            (float) $maximum <= 0) {
            $errors['investment_range_max'] = 'Maximum investment must be greater than zero.';
        }

        if ($errors !== []) {
            return ['profile' => null, 'errors' => $errors];
        }

        return [
            'profile' => [
                'name' => $name,
                'firm' => $firm,
                'investor_type' => $investorType,
                'location' => $location,
                'website' => $website,
                'contact_phone' => $phone,
                'investment_interests' => $interests,
                'preferred_industries' => $industries,
                'preferred_stages' => $stages,
                'preferred_locations' => $locations,
                'investment_range_min' => $minimum,
                'investment_range_max' => $maximum,
                'description' => $description,
            ],
            'errors' => [],
        ];
    }

    public function all(): array
    {
        $rows = db()->query(
            self::PROFILE_SELECT
            . " WHERE u.verification_status = 'APPROVED'"
            . ' ORDER BY i.id DESC'
        )->fetchAll();

        return array_map([$this, 'publicProfile'], $rows);
    }

    public function findById(string $id): ?array
    {
        $statement = db()->prepare(
            self::PROFILE_SELECT
            . " WHERE i.id = ? AND u.verification_status = 'APPROVED' LIMIT 1"
        );
        $statement->execute([$id]);
        $profile = $statement->fetch();

        return $profile ? $this->decodeProfile($profile) : null;
    }

    public function findByUserId(int $userId): ?array
    {
        $statement = db()->prepare(
            self::PROFILE_SELECT . ' WHERE i.user_id = ? LIMIT 1'
        );
        $statement->execute([$userId]);
        $profile = $statement->fetch();

        return $profile ? $this->decodeProfile($profile) : null;
    }

    public function createProfile(int $userId, array $profile): int
    {
        $statement = db()->prepare(
            'INSERT INTO investors (
                user_id, name, firm, investment_range_min,
                investment_range_max, description, investor_type, location,
                website, contact_phone, investment_interests,
                preferred_industries, preferred_stages, preferred_locations
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $userId,
            $profile['name'],
            $profile['firm'],
            $profile['investment_range_min'],
            $profile['investment_range_max'],
            $profile['description'],
            $profile['investor_type'],
            $profile['location'],
            $profile['website'],
            $profile['contact_phone'],
            $profile['investment_interests'],
            json_encode($profile['preferred_industries'], JSON_THROW_ON_ERROR),
            json_encode($profile['preferred_stages'], JSON_THROW_ON_ERROR),
            json_encode($profile['preferred_locations'], JSON_THROW_ON_ERROR),
        ]);

        return (int) db()->lastInsertId();
    }

    public function updateProfileForUser(int $userId, array $profile): bool
    {
        $statement = db()->prepare(
            'UPDATE investors
             SET name = ?, firm = ?, investment_range_min = ?,
                 investment_range_max = ?, description = ?, investor_type = ?,
                 location = ?, website = ?, contact_phone = ?,
                 investment_interests = ?, preferred_industries = ?,
                 preferred_stages = ?, preferred_locations = ?
             WHERE user_id = ?'
        );

        return $statement->execute([
            $profile['name'],
            $profile['firm'],
            $profile['investment_range_min'],
            $profile['investment_range_max'],
            $profile['description'],
            $profile['investor_type'],
            $profile['location'],
            $profile['website'],
            $profile['contact_phone'],
            $profile['investment_interests'],
            json_encode($profile['preferred_industries'], JSON_THROW_ON_ERROR),
            json_encode($profile['preferred_stages'], JSON_THROW_ON_ERROR),
            json_encode($profile['preferred_locations'], JSON_THROW_ON_ERROR),
            $userId,
        ]);
    }

    public function updateImageForUser(int $userId, string $filename): bool
    {
        $statement = db()->prepare(
            'UPDATE investors SET profile_image_path = ? WHERE user_id = ?'
        );

        return $statement->execute([$filename, $userId]);
    }

    public function investmentsForUser(int $userId): array
    {
        $profile = $this->findByUserId($userId);
        if ($profile === null) {
            return [];
        }

        $statement = db()->prepare(
            'SELECT
                inv.id,
                inv.amount,
                inv.status,
                inv.created_at,
                s.id AS startup_id,
                s.name AS startup_name,
                s.industry_id,
                industries.name AS industry,
                s.stage AS funding_stage,
                s.location
             FROM investments inv
             INNER JOIN startups s ON s.id = inv.startup_id
             LEFT JOIN industries ON industries.id = s.industry_id
             WHERE inv.investor_id = ?
             ORDER BY inv.created_at DESC, inv.id DESC'
        );
        $statement->execute([$profile['id']]);

        return $statement->fetchAll();
    }

    public function dashboard(int $userId): array
    {
        $profile = $this->findByUserId($userId);
        $investorId = $profile['id'] ?? null;

        $fundingOpportunities = (int) db()->query(
            "SELECT COUNT(*) FROM funding_requests WHERE status = 'open'"
        )->fetchColumn();

        $totalInvested = 0;
        $investmentCount = 0;
        $matchCount = 0;
        $statement = db()->prepare(
            'SELECT name, email FROM users WHERE id = ? LIMIT 1'
        );
        $statement->execute([$userId]);
        $user = $statement->fetch() ?: null;

        if ($investorId !== null) {
            $statement = db()->prepare(
                "SELECT
                    COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) AS total_invested,
                    COUNT(*) AS investment_count
                 FROM investments
                 WHERE investor_id = ?"
            );
            $statement->execute([$investorId]);
            $investmentStats = $statement->fetch();
            $totalInvested = $investmentStats['total_invested'];
            $investmentCount = (int) $investmentStats['investment_count'];

            $statement = db()->prepare(
                'SELECT COUNT(*) FROM matches WHERE investor_id = ?'
            );
            $statement->execute([$investorId]);
            $matchCount = (int) $statement->fetchColumn();
        }

        return [
            'profile' => $profile ? $this->withCompletion($profile) : null,
            'user' => $user,
            'stats' => [
                'profile_completion' => $profile
                    ? $this->completion($profile)
                    : 0,
                'total_invested' => $totalInvested,
                'investment_count' => $investmentCount,
                'match_count' => $matchCount,
                'funding_opportunity_count' => $fundingOpportunities,
            ],
        ];
    }

    public function publicProfile(array $profile): array
    {
        $profile = $this->decodeProfile($profile);
        unset($profile['user_id'], $profile['email'], $profile['contact_phone']);
        $profile['organization'] = $profile['firm'];
        $profile['industry'] = $profile['preferred_industries'][0] ?? '';

        return $profile;
    }

    public function withCompletion(array $profile): array
    {
        $profile['profile_completion'] = $this->completion($profile);

        return $profile;
    }

    private function completion(array $profile): int
    {
        $checks = [
            !empty($profile['name']),
            !empty($profile['firm']),
            !empty($profile['investor_type']),
            !empty($profile['location']),
            !empty($profile['website']),
            !empty($profile['description']),
            !empty($profile['contact_phone']),
            !empty($profile['investment_interests']),
            !empty($profile['preferred_industries']),
            !empty($profile['preferred_stages']),
            !empty($profile['preferred_locations']),
            (float) ($profile['investment_range_max'] ?? 0) > 0 ||
                $profile['investment_range_max'] === null,
            !empty($profile['profile_image_path']),
        ];

        return (int) round(
            (count(array_filter($checks)) / count($checks)) * 100
        );
    }

    private function decodeProfile(array $profile): array
    {
        foreach ([
            'preferred_industries',
            'preferred_stages',
            'preferred_locations',
        ] as $field) {
            if (is_array($profile[$field] ?? null)) {
                continue;
            }
            $decoded = json_decode((string) ($profile[$field] ?? ''), true);
            $profile[$field] = is_array($decoded) ? $decoded : [];
        }

        return $profile;
    }

    private static function text($value, string $field, array &$errors): string
    {
        if (!is_string($value)) {
            $errors[$field] = 'This field must be text.';
            return '';
        }

        return trim($value);
    }

    private static function stringList(
        $value,
        string $field,
        ?array $allowed,
        int $maximum,
        array &$errors
    ): array {
        if (is_string($value) && $value !== '') {
            $value = [$value];
        }
        if (!is_array($value)) {
            $errors[$field] = 'Select valid options.';
            return [];
        }
        if (count($value) > $maximum) {
            $errors[$field] = 'Too many options were selected.';
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                $errors[$field] = 'Select valid options.';
                return [];
            }
            $item = trim($item);
            if ($item === '' || strlen($item) > 120 ||
                ($allowed !== null && !in_array($item, $allowed, true))) {
                $errors[$field] = 'One or more selected options are invalid.';
                return [];
            }
            if (!in_array($item, $result, true)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    private static function amount(
        $value,
        string $field,
        array &$errors,
        bool $allowEmpty = false
    ): ?string {
        if ($allowEmpty && ($value === null || $value === '')) {
            return null;
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            $errors[$field] = 'Enter a valid amount.';
            return null;
        }

        $value = trim((string) $value);
        if (!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/', $value)) {
            $errors[$field] = 'Enter a non-negative amount with up to two decimals.';
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private static function registrationRange($value, array &$errors): array
    {
        if (!is_string($value)) {
            $errors['investment_range'] = 'Choose a valid investment range.';
            return [null, null];
        }

        $ranges = [
            'under-25000' => ['0', '24999.99'],
            '25000-100000' => ['25000', '100000'],
            '100000-500000' => ['100000', '500000'],
            '500000-1000000' => ['500000', '1000000'],
            'over-1000000' => ['1000000.01', null],
        ];
        if (!isset($ranges[$value])) {
            $errors['investment_range'] = 'Choose a valid investment range.';
            return [null, null];
        }

        return $ranges[$value];
    }
}
