<?php

require_once __DIR__ . '/../Models/Match.php';
require_once __DIR__ . '/NotificationService.php';

class MatchingService
{
    private const STAGE_ORDER = [
        'idea' => 0,
        'pre-seed' => 1,
        'seed' => 2,
        'series-a' => 3,
        'growth' => 4,
    ];

    private const INDUSTRY_TERMS = [
        'agriculture' => ['agriculture', 'agritech', 'agtech', 'farming'],
        'climate-energy' => [
            'climate',
            'energy',
            'cleantech',
            'renewable',
            'renewables',
        ],
        'education' => ['education', 'edtech', 'learning'],
        'finance' => ['finance', 'financial', 'fintech', 'banking'],
        'healthcare' => ['health', 'healthcare', 'medtech'],
        'technology' => ['technology', 'tech', 'software', 'saas'],
        'other' => ['other', 'diversified'],
    ];

    private const INDUSTRY_ALIASES = [
        'agri-tech' => 'agriculture',
        'agritech' => 'agriculture',
        'agtech' => 'agriculture',
        'farming' => 'agriculture',
        'climate-and-energy' => 'climate-energy',
        'clean-energy' => 'climate-energy',
        'cleantech' => 'climate-energy',
        'edtech' => 'education',
        'learning' => 'education',
        'financial-services' => 'finance',
        'fintech' => 'finance',
        'banking' => 'finance',
        'health' => 'healthcare',
        'medtech' => 'healthcare',
        'software' => 'technology',
        'saas' => 'technology',
    ];

    private const CRITERIA = [
        'industry',
        'stage',
        'investment',
        'location',
    ];

    private array $weights;

    public function __construct(?array $configuration = null)
    {
        $configuration = $configuration ??
            require __DIR__ . '/../../config/matching.php';
        $weights = $configuration['weights'] ?? null;

        if (!is_array($weights) ||
            array_diff(self::CRITERIA, array_keys($weights)) !== []) {
            throw new InvalidArgumentException(
                'Matching weights must define every compatibility criterion.'
            );
        }

        $total = 0;
        foreach (self::CRITERIA as $criterion) {
            if (!is_numeric($weights[$criterion]) ||
                (float) $weights[$criterion] < 0) {
                throw new InvalidArgumentException(
                    'Matching weights must be non-negative numbers.'
                );
            }
            $weights[$criterion] = (float) $weights[$criterion];
            $total += $weights[$criterion];
        }
        if (abs($total - 100) > 0.00001) {
            throw new InvalidArgumentException(
                'Matching weights must total 100.'
            );
        }

        $this->weights = $weights;
    }

    public function refreshForInvestorUser(int $userId): int
    {
        $investor = $this->activeInvestorForUser($userId);
        if ($investor === null) {
            return 0;
        }

        return $this->refreshPairs($this->activeStartups(), [$investor]);
    }

    public function refreshForStartupUser(int $userId): int
    {
        $startup = $this->activeStartupForUser($userId);
        if ($startup === null) {
            return 0;
        }

        return $this->refreshPairs([$startup], $this->activeInvestors());
    }

    public function refreshAll(): int
    {
        return $this->refreshPairs(
            $this->activeStartups(),
            $this->activeInvestors()
        );
    }

    public function requestConnection(
        int $matchId,
        int $startupUserId,
        string $message
    ): array {
        $message = trim($message);
        if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
            throw new InvalidArgumentException(
                'Introduction must contain between 10 and 2000 characters.'
            );
        }

        $pdo = db();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'SELECT m.id, m.status, s.user_id AS startup_user_id,
                        i.user_id AS investor_user_id,
                        iu.status AS investor_status,
                        s.name AS startup_name
                 FROM matches m
                 INNER JOIN startups s ON s.id = m.startup_id
                 INNER JOIN investors i ON i.id = m.investor_id
                 INNER JOIN users iu ON iu.id = i.user_id
                 WHERE m.id = ?
                 FOR UPDATE'
            );
            $statement->execute([$matchId]);
            $match = $statement->fetch();

            if (!$match) {
                throw new RuntimeException('Match not found.');
            }
            if ((int) $match['startup_user_id'] !== $startupUserId) {
                throw new RuntimeException('You do not own this startup match.');
            }
            if ($match['investor_status'] !== 'active') {
                throw new RuntimeException('The investor account is not eligible.');
            }
            if (in_array($match['status'], ['connection_requested', 'accepted', 'connected'], true)) {
                throw new RuntimeException('An active connection request already exists.');
            }

            $update = $pdo->prepare(
                'UPDATE matches
                 SET status = ?, connection_request_message = ?,
                     connection_requested_by_user_id = ?,
                     connection_requested_at = CURRENT_TIMESTAMP,
                     connection_responded_at = NULL,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $update->execute([
                'connection_requested',
                $message,
                $startupUserId,
                $matchId,
            ]);

            (new NotificationService())->connectionRequested(
                (int) $match['investor_user_id'],
                $matchId,
                (string) $match['startup_name']
            );

            $pdo->commit();
            return ['status' => 'connection_requested'];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function acceptConnection(int $matchId, int $investorUserId): array
    {
        $pdo = db();
        $pdo->beginTransaction();

        try {
            $match = $this->lockConnectionMatch(
                $pdo,
                $matchId,
                $investorUserId,
                'investor'
            );
            if ($match['status'] !== 'connection_requested') {
                throw new RuntimeException('The connection request is not pending.');
            }

            $update = $pdo->prepare(
                'UPDATE matches
                 SET status = ?,
                     connection_responded_at = CURRENT_TIMESTAMP,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $update->execute(['accepted', $matchId]);

            $conversationInsert = $pdo->prepare(
                'INSERT INTO conversations (match_id)
                 VALUES (?)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
            );
            $conversationInsert->execute([$matchId]);
            $conversationId = (int) $pdo->lastInsertId();

            (new NotificationService())->connectionAccepted(
                (int) $match['startup_user_id'],
                $matchId,
                (string) $match['investor_name']
            );

            $pdo->commit();
            return [
                'status' => 'accepted',
                'conversation_id' => $conversationId,
            ];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function declineConnection(int $matchId, int $investorUserId): array
    {
        $pdo = db();
        $pdo->beginTransaction();

        try {
            $match = $this->lockConnectionMatch(
                $pdo,
                $matchId,
                $investorUserId,
                'investor'
            );
            if ($match['status'] !== 'connection_requested') {
                throw new RuntimeException('The connection request is not pending.');
            }

            $update = $pdo->prepare(
                'UPDATE matches
                 SET status = ?,
                     connection_responded_at = CURRENT_TIMESTAMP,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            );
            $update->execute(['declined', $matchId]);

            (new NotificationService())->connectionDeclined(
                (int) $match['startup_user_id'],
                $matchId,
                (string) $match['investor_name']
            );

            $pdo->commit();
            return ['status' => 'declined'];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    private function lockConnectionMatch(
        PDO $pdo,
        int $matchId,
        int $investorUserId,
        string $ownerRole
    ): array {
        $statement = $pdo->prepare(
            'SELECT m.id, m.status,
                    s.user_id AS startup_user_id,
                    i.user_id AS investor_user_id,
                    i.name AS investor_name,
                    iu.status AS investor_status
             FROM matches m
             INNER JOIN startups s ON s.id = m.startup_id
             INNER JOIN investors i ON i.id = m.investor_id
             INNER JOIN users iu ON iu.id = i.user_id
             WHERE m.id = ?
             FOR UPDATE'
        );
        $statement->execute([$matchId]);
        $match = $statement->fetch();

        if (!$match) {
            throw new RuntimeException('Match not found.');
        }
        if ($ownerRole !== 'investor' ||
            (int) $match['investor_user_id'] !== $investorUserId) {
            throw new RuntimeException('You do not own this investor match.');
        }
        if ($match['investor_status'] !== 'active') {
            throw new RuntimeException('The investor account is not active.');
        }

        return $match;
    }

    public function calculateCompatibility(
        array $startup,
        array $investor
    ): array {
        [$industryScore, $industryReason] = $this->industryCompatibility(
            $startup,
            $investor
        );
        [$stageScore, $stageReason] = $this->stageCompatibility(
            $startup,
            $investor
        );
        [$investmentScore, $investmentReason] = $this->investmentCompatibility(
            $startup,
            $investor
        );
        [$locationScore, $locationReason] = $this->locationCompatibility(
            $startup,
            $investor
        );

        $scores = [
            'industry' => $industryScore,
            'stage' => $stageScore,
            'investment' => $investmentScore,
            'location' => $locationScore,
        ];
        $reasons = [
            'industry' => $industryReason,
            'stage' => $stageReason,
            'investment' => $investmentReason,
            'location' => $locationReason,
        ];
        $score = 0;
        foreach ($scores as $criterion => $componentScore) {
            $score += $componentScore * $this->weights[$criterion] / 100;
        }

        return [
            'score' => round($score, 2),
            'industry_score' => (float) $industryScore,
            'stage_score' => (float) $stageScore,
            'investment_score' => (float) $investmentScore,
            'location_score' => (float) $locationScore,
            'reasons' => $reasons,
        ];
    }

    private function refreshPairs(array $startups, array $investors): int
    {
        $matches = [];
        foreach ($startups as $startup) {
            foreach ($investors as $investor) {
                $compatibility = $this->calculateCompatibility(
                    $startup,
                    $investor
                );
                $matches[] = [
                    'startup_id' => (int) $startup['id'],
                    'investor_id' => (int) $investor['id'],
                ] + $compatibility;
            }
        }

        return (new MatchEntity())->upsertBatch($matches);
    }

    private function activeStartupForUser(int $userId): ?array
    {
        $statement = db()->prepare(
            $this->startupSelect() . '
             WHERE s.user_id = ?
             LIMIT 1'
        );
        $statement->execute([$userId]);
        $startup = $statement->fetch();

        return $startup ?: null;
    }

    private function activeStartups(): array
    {
        return db()->query(
            $this->startupSelect() . ' ORDER BY s.id'
        )->fetchAll();
    }

    private function startupSelect(): string
    {
        return '
            SELECT
                s.id,
                industries.name AS industry,
                s.stage,
                s.funding_needed,
                s.location
            FROM startups s
            INNER JOIN users u
                ON u.id = s.user_id
                AND u.role = \'startup\'
                AND u.status = \'active\'
                AND u.verification_status = \'APPROVED\'
            LEFT JOIN industries ON industries.id = s.industry_id';
    }

    private function activeInvestorForUser(int $userId): ?array
    {
        $statement = db()->prepare(
            $this->investorSelect() . '
             WHERE i.user_id = ?
             LIMIT 1'
        );
        $statement->execute([$userId]);
        $investor = $statement->fetch();

        return $investor ?: null;
    }

    private function activeInvestors(): array
    {
        return db()->query(
            $this->investorSelect() . ' ORDER BY i.id'
        )->fetchAll();
    }

    private function investorSelect(): string
    {
        return '
            SELECT
                i.id,
                i.investment_range_min,
                i.investment_range_max,
                i.investment_interests,
                i.preferred_industries,
                i.preferred_stages,
                i.preferred_locations
            FROM investors i
            INNER JOIN users u
                ON u.id = i.user_id
                AND u.role = \'investor\'
                AND u.status = \'active\'
                AND u.verification_status = \'APPROVED\'';
    }

    private function industryCompatibility(
        array $startup,
        array $investor
    ): array {
        $industry = self::industryKey((string) ($startup['industry'] ?? ''));
        if ($industry === '') {
            return [0, 'Industry information is missing.'];
        }

        $preferences = self::decodeList($investor['preferred_industries'] ?? []);
        foreach ($preferences as $preference) {
            if (self::industryKey((string) $preference) === $industry) {
                return [100, 'Industry matches a selected preference.'];
            }
        }

        $interests = self::normalize(
            (string) ($investor['investment_interests'] ?? '')
        );
        foreach (self::INDUSTRY_TERMS[$industry] ?? [$industry] as $term) {
            if (self::containsPhrase($interests, self::normalize($term))) {
                return [85, 'Industry is mentioned in investment interests.'];
            }
        }

        if ($preferences === [] && $interests === '') {
            return [0, 'Investor industry interests are missing.'];
        }

        return [0, 'No industry overlap was found.'];
    }

    private function stageCompatibility(
        array $startup,
        array $investor
    ): array {
        $stage = self::key((string) ($startup['stage'] ?? ''));
        $stages = self::decodeList($investor['preferred_stages'] ?? []);
        if (!isset(self::STAGE_ORDER[$stage]) || $stages === []) {
            return [0, 'Startup stage or investor stage preferences are missing.'];
        }

        $best = 0;
        foreach ($stages as $preferredStage) {
            $preferredStage = self::key((string) $preferredStage);
            if (!isset(self::STAGE_ORDER[$preferredStage])) {
                continue;
            }
            $distance = abs(
                self::STAGE_ORDER[$stage] -
                self::STAGE_ORDER[$preferredStage]
            );
            $best = max($best, max(0, 100 - ($distance * 30)));
        }
        if ($best === 100) {
            return [100, 'Funding stage is an exact preference.'];
        }
        if ($best > 0) {
            return [$best, 'Funding stage is close to a preferred stage.'];
        }

        return [0, 'Funding stage is not close to a preferred stage.'];
    }

    private function investmentCompatibility(
        array $startup,
        array $investor
    ): array {
        $amount = self::number($startup['funding_needed'] ?? null);
        $minimum = self::number($investor['investment_range_min'] ?? null);
        $maximum = self::number($investor['investment_range_max'] ?? null);
        if ($amount <= 0 || ($minimum <= 0 && $maximum <= 0)) {
            return [0, 'Funding requirement or investment range is missing.'];
        }

        if ($amount < $minimum && $minimum > 0) {
            $score = min(100, ($amount / $minimum) * 100);
            return [
                round($score, 2),
                'Funding requirement is below the investor minimum.',
            ];
        }
        if ($maximum > 0 && $amount > $maximum) {
            $score = min(100, ($maximum / $amount) * 100);
            return [
                round($score, 2),
                'Funding requirement exceeds the investor maximum.',
            ];
        }

        return [100, 'Funding requirement is within the investment range.'];
    }

    private function locationCompatibility(
        array $startup,
        array $investor
    ): array {
        $location = self::normalize((string) ($startup['location'] ?? ''));
        $preferences = self::decodeList($investor['preferred_locations'] ?? []);
        if ($location === '' || $preferences === []) {
            return [0, 'Startup location or investor location preferences are missing.'];
        }

        foreach ($preferences as $preference) {
            $preference = self::normalize((string) $preference);
            if ($preference !== '' && $location === $preference) {
                return [100, 'Startup location exactly matches a preference.'];
            }
        }
        foreach ($preferences as $preference) {
            $preference = self::normalize((string) $preference);
            if ($preference !== '' &&
                (self::containsPhrase($location, $preference) ||
                    self::containsPhrase($preference, $location))) {
                return [80, 'Startup location is within a preferred area.'];
            }
        }

        return [0, 'Startup location does not match a preferred area.'];
    }

    private static function decodeList($value): array
    {
        if (is_array($value)) {
            return array_values(array_filter($value, 'is_string'));
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        return is_array($decoded)
            ? array_values(array_filter($decoded, 'is_string'))
            : [];
    }

    private static function normalize(string $value): string
    {
        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }

        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);
        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }

    private static function key(string $value): string
    {
        return str_replace(' ', '-', self::normalize($value));
    }

    private static function industryKey(string $value): string
    {
        $key = self::key($value);
        return self::INDUSTRY_ALIASES[$key] ?? $key;
    }

    private static function containsPhrase(string $text, string $phrase): bool
    {
        return $phrase !== '' &&
            strpos(' ' . $text . ' ', ' ' . $phrase . ' ') !== false;
    }

    private static function number($value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
