<?php

require_once __DIR__ . '/../app/Helpers/functions.php';
require_once __DIR__ . '/../app/Services/MatchingService.php';

$pdo = db();
$tableCounts = static function (PDO $connection): array {
    $counts = [];
    foreach (['users', 'startups', 'investors', 'matches'] as $table) {
        $counts[$table] = (int) $connection
            ->query('SELECT COUNT(*) FROM ' . $table)
            ->fetchColumn();
    }
    return $counts;
};
$assert = static function ($condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
};

$before = $tableCounts($pdo);
$startupUserId = $pdo->query(
    "SELECT u.id FROM users u
     WHERE u.role = 'startup' AND u.status = 'active'
       AND NOT EXISTS (SELECT 1 FROM startups s WHERE s.user_id = u.id)
     ORDER BY u.id LIMIT 1"
)->fetchColumn();
$investorUserId = $pdo->query(
    "SELECT u.id FROM users u
     WHERE u.role = 'investor' AND u.status = 'active'
       AND NOT EXISTS (SELECT 1 FROM investors i WHERE i.user_id = u.id)
     ORDER BY u.id LIMIT 1"
)->fetchColumn();
$industryId = $pdo->query(
    "SELECT id FROM industries WHERE LOWER(name) = 'technology' LIMIT 1"
)->fetchColumn();

$assert(
    $startupUserId !== false && $investorUserId !== false && $industryId !== false,
    'An active startup, investor, and technology industry are available for database QA.'
);

$pdo->beginTransaction();
try {
    $startupInsert = $pdo->prepare(
        'INSERT INTO startups (
            user_id, name, industry_id, description, funding_needed,
            stage, location
        ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $startupInsert->execute([
        $startupUserId,
        'Temporary matching QA startup',
        $industryId,
        'Temporary integration-test profile',
        50000,
        'seed',
        'Addis Ababa',
    ]);
    $startupId = (int) $pdo->lastInsertId();

    $investorInsert = $pdo->prepare(
        'INSERT INTO investors (
            user_id, name, firm, investment_range_min, investment_range_max,
            investor_type, location, investment_interests, preferred_industries,
            preferred_stages, preferred_locations
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $investorInsert->execute([
        $investorUserId,
        'Temporary matching QA investor',
        'Temporary integration-test firm',
        25000,
        100000,
        'angel',
        'Addis Ababa',
        '',
        json_encode(['technology']),
        json_encode(['seed']),
        json_encode(['Addis Ababa']),
    ]);
    $investorId = (int) $pdo->lastInsertId();

    $service = new MatchingService();
    $assert(
        $service->refreshForStartupUser((int) $startupUserId) === 1,
        'A startup refresh generates its eligible investor pair.'
    );
    $assert(
        $service->refreshForInvestorUser((int) $investorUserId) === 1,
        'An investor refresh updates the existing pair instead of duplicating it.'
    );

    $matchQuery = $pdo->prepare(
        'SELECT id, score, industry_score, stage_score, investment_score,
                location_score, reasons
         FROM matches WHERE startup_id = ? AND investor_id = ?'
    );
    $matchQuery->execute([$startupId, $investorId]);
    $perfectMatch = $matchQuery->fetch();
    $assert(
        (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn() ===
            $before['matches'] + 1,
        'The unique startup/investor pair persists exactly once.'
    );
    $assert(
        (float) $perfectMatch['score'] === 100.0 &&
            (float) $perfectMatch['industry_score'] === 100.0 &&
            (float) $perfectMatch['stage_score'] === 100.0 &&
            (float) $perfectMatch['investment_score'] === 100.0 &&
            (float) $perfectMatch['location_score'] === 100.0,
        'Database compatibility fields contain the expected perfect scores.'
    );
    $assert(
        count(json_decode($perfectMatch['reasons'], true) ?: []) === 4,
        'Database match explanations persist for all four criteria.'
    );

    $matchModel = new MatchEntity();
    $startupMatches = $matchModel->forStartup((int) $startupUserId);
    $investorMatches = $matchModel->forInvestor((int) $investorUserId);
    $adminMatches = $matchModel->forAdmin();
    $assert(
        count($startupMatches) === 1 &&
            count($investorMatches) === 1 &&
            count($adminMatches) === $before['matches'] + 1 &&
            (int) $startupMatches[0]['id'] === (int) $perfectMatch['id'] &&
            (int) $investorMatches[0]['id'] === (int) $perfectMatch['id'] &&
            (int) $adminMatches[0]['id'] === (int) $perfectMatch['id'],
        'Startup, investor, and admin queries return only their authorized match records.'
    );
    $assert(
        $matchModel->forStartup((int) $investorUserId) === [],
        'A different role account cannot retrieve the match as its own.'
    );

    $updateStartup = $pdo->prepare(
        "UPDATE startups SET funding_needed = ?, stage = ?, location = ?
         WHERE id = ?"
    );
    $updateStartup->execute([200000, 'growth', 'Hawassa', $startupId]);
    $service->refreshForStartupUser((int) $startupUserId);
    $matchQuery->execute([$startupId, $investorId]);
    $updatedMatch = $matchQuery->fetch();
    $assert(
        (float) $updatedMatch['score'] === 57.0 &&
            (float) $updatedMatch['stage_score'] === 40.0 &&
            (float) $updatedMatch['investment_score'] === 50.0 &&
            (float) $updatedMatch['location_score'] === 0.0,
        'Changed profile criteria recalculate and persist the compatibility score.'
    );

    $updateInvestor = $pdo->prepare(
        'UPDATE investors
         SET investment_range_min = ?, investment_range_max = ?,
             preferred_industries = ?, preferred_stages = ?,
             preferred_locations = ?
         WHERE id = ?'
    );
    $updateInvestor->execute([
        150000,
        250000,
        json_encode(['agriculture']),
        json_encode(['growth']),
        json_encode(['Hawassa']),
        $investorId,
    ]);
    $assert(
        $service->refreshForInvestorUser((int) $investorUserId) === 1,
        'An investor profile refresh updates its existing startup pair.'
    );
    $matchQuery->execute([$startupId, $investorId]);
    $updatedByInvestorMatch = $matchQuery->fetch();
    $assert(
        (float) $updatedByInvestorMatch['score'] === 65.0 &&
            (float) $updatedByInvestorMatch['industry_score'] === 0.0 &&
            (float) $updatedByInvestorMatch['stage_score'] === 100.0 &&
            (float) $updatedByInvestorMatch['investment_score'] === 100.0 &&
            (float) $updatedByInvestorMatch['location_score'] === 100.0,
        'Changed investor preferences recalculate the saved compatibility score.'
    );
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

$after = $tableCounts($pdo);
$assert(
    $after === $before,
    'Database QA transaction rolled back without changing existing records.'
);
