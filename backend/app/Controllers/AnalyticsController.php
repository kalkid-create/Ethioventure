<?php

declare(strict_types=1);

require_once __DIR__ . '/../Middleware/AdminMiddleware.php';

class AnalyticsController
{
    public function charts(): void
    {
        AdminMiddleware::check();

        try {
            $pdo = db();

            // 1. Startup registration growth (last 7 months)
            $startupStmt = $pdo->query("
                SELECT
                    DATE_FORMAT(created_at, '%Y-%m') AS month,
                    COUNT(*) AS total
                FROM users
                WHERE role = 'startup'
                  AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                ORDER BY month ASC
            ");

            $startupRows = $startupStmt->fetchAll(PDO::FETCH_ASSOC);

            $startupGrowth = [
                'labels' => [],
                'values' => []
            ];

            foreach ($startupRows as $row) {
                $startupGrowth['labels'][] = $row['month'];
                $startupGrowth['values'][] = (int) $row['total'];
            }

            // 2. Investment trends
            $investmentStmt = $pdo->query("
                SELECT
                    DATE_FORMAT(created_at, '%Y-%m') AS month,
                    SUM(amount) AS total
                FROM investments
                WHERE status IN ('approved', 'completed')
                  AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                ORDER BY month ASC
            ");
            $investmentTrends = [
                'labels' => [],
                'values' => [],
            ];
            foreach ($investmentStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $investmentTrends['labels'][] = $row['month'];
                $investmentTrends['values'][] = (float) $row['total'];
            }

            // 3. Funding distribution
            $fundingDistributionStmt = $pdo->query("
                SELECT
                    s.id,
                    s.name AS startup_name,
                    SUM(fr.amount) AS total_requested
                FROM funding_requests fr
                INNER JOIN startups s ON s.id = fr.startup_id
                WHERE fr.status IN ('open', 'funded')
                GROUP BY s.id, s.name
                ORDER BY total_requested DESC
            ");

            $fundingDistributionRows =
                $fundingDistributionStmt->fetchAll(PDO::FETCH_ASSOC);

            $fundingDistribution = [
                'labels' => [],
                'values' => []
            ];

            foreach ($fundingDistributionRows as $row) {
                $fundingDistribution['labels'][] = $row['startup_name'];
                $fundingDistribution['values'][] =
                    (float) $row['total_requested'];
            }

            // 4. Startup statistics
            $startupStatusStmt = $pdo->query("
                SELECT
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS verified,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending
                FROM users
                WHERE role = 'startup'
            ");
            $startupStatus = $startupStatusStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $industryStmt = $pdo->query("
                SELECT industries.name AS label, COUNT(*) AS total
                FROM startups
                INNER JOIN industries ON industries.id = startups.industry_id
                WHERE industries.name IS NOT NULL
                  AND TRIM(industries.name) <> ''
                GROUP BY industries.id, industries.name
                ORDER BY industries.name ASC
            ");

            $industryStatistics = [
                'labels' => [],
                'values' => []
            ];

            foreach ($industryStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $industryStatistics['labels'][] = $row['label'];
                $industryStatistics['values'][] = (int) $row['total'];
            }

            $fundingStageStmt = $pdo->query("
                SELECT stage AS label, COUNT(*) AS total
                FROM startups
                WHERE stage IS NOT NULL
                  AND TRIM(stage) <> ''
                GROUP BY stage
                ORDER BY stage ASC
            ");

            $fundingStageStatistics = [
                'labels' => [],
                'values' => []
            ];

            foreach ($fundingStageStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $fundingStageStatistics['labels'][] = $row['label'];
                $fundingStageStatistics['values'][] = (int) $row['total'];
            }

            $startupStatistics = [
                'verified' => (int) ($startupStatus['verified'] ?? 0),
                'pending' => (int) ($startupStatus['pending'] ?? 0),
                'industryStatistics' => $industryStatistics,
                'fundingStageStatistics' => $fundingStageStatistics
            ];

            json_response([
                'startupGrowth' => $startupGrowth,
                'investmentTrends' => $investmentTrends,
                'fundingDistribution' => $fundingDistribution,
                'industryStatistics' => $industryStatistics,
                'fundingStageStatistics' => $fundingStageStatistics,
                'startupStatistics' => $startupStatistics
            ]);

        } catch (PDOException $e) {
            error_log('Analytics charts error: ' . $e->getMessage());

            json_response([
                'error' => 'Unable to retrieve analytics data.'
            ], 500);
        }
    }
}