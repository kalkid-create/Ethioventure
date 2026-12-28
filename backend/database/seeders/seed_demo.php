<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__, 2));
require __DIR__ . '/../../config/database.php';
require __DIR__ . '/../../app/Helpers/security.php';
require __DIR__ . '/../../app/Models/Startup.php';
require __DIR__ . '/../../app/Models/Investor.php';
require __DIR__ . '/../../app/Models/Match.php';
require __DIR__ . '/../../app/Models/Conversation.php';
require __DIR__ . '/../../app/Services/MatchingService.php';

$environment = strtolower((string) env('APP_ENV', 'production'));
if (!in_array($environment, ['local', 'development', 'testing'], true)) {
    fwrite(STDERR, "Demo seeding is permitted only in local/development/testing.\n");
    exit(1);
}

$pdo = db();
$requiredColumns = [
    'matches' => [
        'industry_score',
        'stage_score',
        'investment_score',
        'location_score',
        'reasons',
        'connection_request_message',
        'connection_requested_by_user_id',
        'connection_requested_at',
        'connection_responded_at',
    ],
    'conversations' => ['updated_at'],
    'messages' => ['recipient_id', 'read_at'],
    'notifications' => [
        'notification_type',
        'related_type',
        'related_id',
        'action_url',
        'read_at',
    ],
];
$columnLookup = $pdo->prepare(
    'SELECT COLUMN_TYPE
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND COLUMN_NAME = ?
     LIMIT 1'
);
$missingSchema = [];
foreach ($requiredColumns as $table => $columns) {
    foreach ($columns as $column) {
        $columnLookup->execute([$table, $column]);
        if ($columnLookup->fetchColumn() === false) {
            $missingSchema[] = $table . '.' . $column;
        }
    }
}
$columnLookup->execute(['matches', 'status']);
$matchStatusType = $columnLookup->fetchColumn();
if (!is_string($matchStatusType) ||
    strpos($matchStatusType, "'connection_requested'") === false) {
    $missingSchema[] = 'matches.status connection-request states';
}
$requiredUniqueIndexes = [
    'matches' => [
        'unique_match' => ['startup_id', 'investor_id'],
    ],
    'conversations' => [
        'uq_conversations_match' => ['match_id'],
    ],
];
$indexColumns = $pdo->prepare(
    'SELECT COLUMN_NAME
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND INDEX_NAME = ?
       AND NON_UNIQUE = 0
     ORDER BY SEQ_IN_INDEX'
);
foreach ($requiredUniqueIndexes as $table => $indexes) {
    foreach ($indexes as $index => $expectedColumns) {
        $indexColumns->execute([$table, $index]);
        if ($indexColumns->fetchAll(PDO::FETCH_COLUMN) !== $expectedColumns) {
            $missingSchema[] = $table . '.' . $index . ' unique index';
        }
    }
}
if ($missingSchema !== []) {
    throw new RuntimeException(
        'Apply the required database migrations before running the demo seeder. '
        . 'Missing schema: ' . implode(', ', $missingSchema)
    );
}

$demoPassword = (string) env('DEMO_ACCOUNT_PASSWORD', '');
if (strlen($demoPassword) < 12) {
    throw new RuntimeException(
        'Set DEMO_ACCOUNT_PASSWORD (at least 12 characters) in the local environment.'
    );
}
$now = date('Y-m-d H:i:s');
$documentDirectory = __DIR__ . '/../../storage/documents';

if (!is_dir($documentDirectory) &&
    !mkdir($documentDirectory, 0750, true) &&
    !is_dir($documentDirectory)) {
    throw new RuntimeException('Unable to create private demo document storage.');
}

function demoPdf(string $title, array $lines): string
{
    $escape = static function (string $text): string {
        return str_replace(
            ['\\', '(', ')'],
            ['\\\\', '\\(', '\\)'],
            $text
        );
    };

    $text = "BT\n/F1 18 Tf\n50 790 Td\n(" . $escape($title) . ") Tj\n";
    $text .= "/F1 11 Tf\n";
    foreach ($lines as $line) {
        $text .= "0 -24 Td\n(" . $escape((string) $line) . ") Tj\n";
    }
    $text .= "ET";

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length ' . strlen($text) . " >>\nstream\n" . $text . "\nendstream",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF\n";

    return $pdf;
}

function ensureDemoUser(
    PDO $pdo,
    string $email,
    string $name,
    string $role,
    string $password
): int {
    $find = $pdo->prepare(
        'SELECT id, role FROM users WHERE email = ? LIMIT 1'
    );
    $find->execute([$email]);
    $existing = $find->fetch();
    $hash = password_hash_value($password);

    if ($existing) {
        if ($existing['role'] !== $role) {
            throw new RuntimeException(
                'Demo email is already used by a different account role: ' . $email
            );
        }
        $update = $pdo->prepare(
            'UPDATE users
             SET name = ?, password_hash = ?, status = ?
             WHERE id = ?'
        );
        $update->execute([$name, $hash, 'active', (int) $existing['id']]);
        return (int) $existing['id'];
    }

    $insert = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role, status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $insert->execute([$name, $email, $hash, $role, 'active']);

    return (int) $pdo->lastInsertId();
}

function ensureIndustry(PDO $pdo, string $industry): int
{
    $statement = $pdo->prepare(
        'INSERT INTO industries (name) VALUES (?)
         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
    );
    $statement->execute([$industry]);
    return (int) $pdo->lastInsertId();
}

function ensureStartup(PDO $pdo, int $userId, array $data): int
{
    $industryId = ensureIndustry($pdo, $data['industry']);
    $find = $pdo->prepare('SELECT id FROM startups WHERE user_id = ? LIMIT 1');
    $find->execute([$userId]);
    $startupId = $find->fetchColumn();

    if ($startupId !== false) {
        $update = $pdo->prepare(
            'UPDATE startups
             SET name = ?, industry_id = ?, description = ?, funding_needed = ?,
                 stage = ?, location = ?, website = ?, contact_email = ?,
                 contact_phone = ?, founded_year = ?, team_size = ?
             WHERE id = ?'
        );
        $update->execute([
            $data['name'],
            $industryId,
            $data['description'],
            $data['funding_needed'],
            $data['stage'],
            $data['location'],
            $data['website'],
            $data['contact_email'],
            $data['contact_phone'],
            $data['founded_year'],
            $data['team_size'],
            (int) $startupId,
        ]);
        return (int) $startupId;
    }

    $insert = $pdo->prepare(
        'INSERT INTO startups
         (user_id, name, industry_id, description, funding_needed, stage,
          location, website, contact_email, contact_phone, founded_year, team_size)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([
        $userId,
        $data['name'],
        $industryId,
        $data['description'],
        $data['funding_needed'],
        $data['stage'],
        $data['location'],
        $data['website'],
        $data['contact_email'],
        $data['contact_phone'],
        $data['founded_year'],
        $data['team_size'],
    ]);
    return (int) $pdo->lastInsertId();
}

function ensureInvestor(PDO $pdo, int $userId, array $data): int
{
    $find = $pdo->prepare('SELECT id FROM investors WHERE user_id = ? LIMIT 1');
    $find->execute([$userId]);
    $investorId = $find->fetchColumn();
    $encodedIndustries = json_encode($data['preferred_industries'], JSON_THROW_ON_ERROR);
    $encodedStages = json_encode($data['preferred_stages'], JSON_THROW_ON_ERROR);
    $encodedLocations = json_encode($data['preferred_locations'], JSON_THROW_ON_ERROR);

    if ($investorId !== false) {
        $update = $pdo->prepare(
            'UPDATE investors
             SET name = ?, firm = ?, investment_range_min = ?,
                 investment_range_max = ?, description = ?, investor_type = ?,
                 location = ?, website = ?, contact_phone = ?,
                 investment_interests = ?, preferred_industries = ?,
                 preferred_stages = ?, preferred_locations = ?
             WHERE id = ?'
        );
        $update->execute([
            $data['name'],
            $data['firm'],
            $data['investment_range_min'],
            $data['investment_range_max'],
            $data['description'],
            $data['investor_type'],
            $data['location'],
            $data['website'],
            $data['contact_phone'],
            $data['investment_interests'],
            $encodedIndustries,
            $encodedStages,
            $encodedLocations,
            (int) $investorId,
        ]);
        return (int) $investorId;
    }

    $insert = $pdo->prepare(
        'INSERT INTO investors
         (user_id, name, firm, investment_range_min, investment_range_max,
          description, investor_type, location, website, contact_phone,
          investment_interests, preferred_industries, preferred_stages,
          preferred_locations)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([
        $userId,
        $data['name'],
        $data['firm'],
        $data['investment_range_min'],
        $data['investment_range_max'],
        $data['description'],
        $data['investor_type'],
        $data['location'],
        $data['website'],
        $data['contact_phone'],
        $data['investment_interests'],
        $encodedIndustries,
        $encodedStages,
        $encodedLocations,
    ]);
    return (int) $pdo->lastInsertId();
}

function trackedId(PDO $pdo, string $seedKey): ?int
{
    $statement = $pdo->prepare(
        'SELECT record_type, record_id
         FROM demo_seed_records WHERE seed_key = ? LIMIT 1'
    );
    $statement->execute([$seedKey]);
    $tracked = $statement->fetch();
    if (!$tracked) {
        return null;
    }

    $tables = [
        'message' => 'messages',
        'notification' => 'notifications',
    ];
    $table = $tables[$tracked['record_type']] ?? null;
    if ($table === null) {
        throw new RuntimeException('Unexpected demo seed record type.');
    }
    $exists = $pdo->prepare('SELECT id FROM ' . $table . ' WHERE id = ? LIMIT 1');
    $exists->execute([(int) $tracked['record_id']]);

    return $exists->fetchColumn() === false
        ? null
        : (int) $tracked['record_id'];
}

function markTracked(PDO $pdo, string $seedKey, string $type, int $id): void
{
    $statement = $pdo->prepare(
        'INSERT INTO demo_seed_records (seed_key, record_type, record_id)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE record_type = VALUES(record_type), record_id = VALUES(record_id)'
    );
    $statement->execute([$seedKey, $type, $id]);
}

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS demo_seed_records (
        seed_key VARCHAR(120) NOT NULL PRIMARY KEY,
        record_type VARCHAR(32) NOT NULL,
        record_id BIGINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB'
);

$startupData = [
    [
        'email' => 'demo.startup1@example.test',
        'user_name' => 'Abel Tesfaye',
        'name' => 'Blue Nile AgriTech',
        'industry' => 'agriculture',
        'description' => 'Blue Nile AgriTech helps smallholder farmers improve yields through climate-smart inputs, market information, and mobile-first advisory services.',
        'funding_needed' => '750000.00',
        'stage' => 'seed',
        'location' => 'Bahir Dar, Ethiopia',
        'website' => 'https://example.test/blue-nile-agritech',
        'contact_phone' => '+251 911 000 101',
        'founded_year' => 2022,
        'team_size' => 12,
    ],
    [
        'email' => 'demo.startup2@example.test',
        'user_name' => 'Mimi Bekele',
        'name' => 'Lemat Learning',
        'industry' => 'education',
        'description' => 'Lemat Learning provides localized digital learning and teacher tools for secondary students, with low-bandwidth lessons in Ethiopian languages.',
        'funding_needed' => '450000.00',
        'stage' => 'pre-seed',
        'location' => 'Addis Ababa, Ethiopia',
        'website' => 'https://example.test/lemat-learning',
        'contact_phone' => '+251 911 000 102',
        'founded_year' => 2023,
        'team_size' => 8,
    ],
    [
        'email' => 'demo.startup3@example.test',
        'user_name' => 'Yonas Alemu',
        'name' => 'Walia Solar Works',
        'industry' => 'climate-energy',
        'description' => 'Walia Solar Works designs and services productive-use solar systems for small businesses and community facilities outside major cities.',
        'funding_needed' => '1200000.00',
        'stage' => 'series-a',
        'location' => 'Hawassa, Ethiopia',
        'website' => 'https://example.test/walia-solar',
        'contact_phone' => '+251 911 000 103',
        'founded_year' => 2021,
        'team_size' => 19,
    ],
];

$investorData = [
    [
        'email' => 'demo.investor1@example.test',
        'user_name' => 'Sara Mekonnen',
        'name' => 'Sara Mekonnen',
        'firm' => 'Rift Valley Impact Partners',
        'investment_range_min' => '100000.00',
        'investment_range_max' => '1500000.00',
        'description' => 'Early-stage impact investor supporting Ethiopian ventures in agriculture, education, and climate resilience.',
        'investor_type' => 'angel',
        'location' => 'Addis Ababa, Ethiopia',
        'website' => 'https://example.test/rift-valley-impact',
        'contact_phone' => '+251 911 000 201',
        'investment_interests' => 'Climate-smart agriculture, education access, and measurable social impact.',
        'preferred_industries' => ['agriculture', 'education', 'climate-energy'],
        'preferred_stages' => ['pre-seed', 'seed', 'series-a'],
        'preferred_locations' => ['Bahir Dar', 'Addis Ababa', 'Hawassa'],
    ],
    [
        'email' => 'demo.investor2@example.test',
        'user_name' => 'Daniel Girma',
        'name' => 'Daniel Girma',
        'firm' => 'Addis Frontier Ventures',
        'investment_range_min' => '250000.00',
        'investment_range_max' => '2500000.00',
        'description' => 'Diaspora-backed venture investor interested in scalable technology and clean-energy businesses operating in Ethiopia.',
        'investor_type' => 'venture-capital',
        'location' => 'Washington, DC, United States',
        'website' => 'https://example.test/addis-frontier',
        'contact_phone' => '+1 202 555 0142',
        'investment_interests' => 'Renewable energy, software platforms, and technology-enabled services.',
        'preferred_industries' => ['climate-energy', 'technology', 'finance'],
        'preferred_stages' => ['seed', 'series-a', 'growth'],
        'preferred_locations' => ['Hawassa', 'Addis Ababa', 'Ethiopia'],
    ],
];

$existingAdminCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'"
)->fetchColumn();
if ($existingAdminCount < 1) {
    throw new RuntimeException(
        'No active admin exists. Demo seeding will not create or alter an admin.'
    );
}

$pdo->beginTransaction();
try {
    $startups = [];
    foreach ($startupData as $data) {
        $userId = ensureDemoUser(
            $pdo,
            $data['email'],
            $data['user_name'],
            'startup',
            $demoPassword
        );
        $profile = $data + [
            'contact_email' => $data['email'],
            'founded_year' => null,
            'team_size' => null,
        ];
        $startups[$data['email']] = [
            'user_id' => $userId,
            'startup_id' => ensureStartup($pdo, $userId, $profile),
        ];
    }

    $investors = [];
    foreach ($investorData as $data) {
        $userId = ensureDemoUser(
            $pdo,
            $data['email'],
            $data['user_name'],
            'investor',
            $demoPassword
        );
        $investors[$data['email']] = [
            'user_id' => $userId,
            'investor_id' => ensureInvestor($pdo, $userId, $data),
        ];
    }

    $matchService = new MatchingService();
    foreach ($startups as $startup) {
        $matchService->refreshForStartupUser($startup['user_id']);
    }

    $matchIds = [];
    $matchPairs = [
        [
            'key' => 'pending-request',
            'startup' => 'demo.startup1@example.test',
            'investor' => 'demo.investor1@example.test',
            'status' => 'connection_requested',
            'message' => 'We are scaling our farmer advisory service and would value a conversation about our seed round.',
        ],
        [
            'key' => 'accepted-connection',
            'startup' => 'demo.startup2@example.test',
            'investor' => 'demo.investor1@example.test',
            'status' => 'accepted',
            'message' => 'We are expanding localized digital learning and would be glad to share our pilot results.',
        ],
        [
            'key' => 'declined-connection',
            'startup' => 'demo.startup3@example.test',
            'investor' => 'demo.investor2@example.test',
            'status' => 'declined',
            'message' => 'We are raising a growth round for productive-use solar deployments in southern Ethiopia.',
        ],
    ];

    foreach ($matchPairs as $pair) {
        $findMatch = $pdo->prepare(
            'SELECT id FROM matches WHERE startup_id = ? AND investor_id = ? LIMIT 1'
        );
        $findMatch->execute([
            $startups[$pair['startup']]['startup_id'],
            $investors[$pair['investor']]['investor_id'],
        ]);
        $matchId = (int) $findMatch->fetchColumn();
        if ($matchId < 1) {
            throw new RuntimeException('Matching refresh did not create a demo pair.');
        }

        $respondedAt = $pair['status'] === 'connection_requested' ? null : $now;
        $requestedBy = $startups[$pair['startup']]['user_id'];
        $update = $pdo->prepare(
            'UPDATE matches
             SET status = ?, connection_request_message = ?,
                 connection_requested_by_user_id = ?,
                 connection_requested_at = ?, connection_responded_at = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        );
        $update->execute([
            $pair['status'],
            $pair['message'],
            $requestedBy,
            $now,
            $respondedAt,
            $matchId,
        ]);
        $matchIds[$pair['key']] = $matchId;
    }

    $fundingRequests = [
        ['demo.startup1@example.test', 'Farmer onboarding and field operations', 'ETB', '750000.00', 'open'],
        ['demo.startup2@example.test', 'Localized learning content and school pilots', 'ETB', '450000.00', 'open'],
        ['demo.startup3@example.test', 'Solar inventory and service network expansion', 'ETB', '1200000.00', 'funded'],
    ];
    foreach ($fundingRequests as [$email, $title, $currency, $amount, $status]) {
        $startupId = $startups[$email]['startup_id'];
        $find = $pdo->prepare(
            'SELECT id FROM funding_requests WHERE startup_id = ? AND title = ? LIMIT 1'
        );
        $find->execute([$startupId, $title]);
        $requestId = $find->fetchColumn();
        if ($requestId === false) {
            $insert = $pdo->prepare(
                'INSERT INTO funding_requests (startup_id, amount, title, description, status)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $startupId,
                $amount,
                $title,
                $currency . ' funding for the next phase of the startup plan and operations.',
                $status,
            ]);
        } else {
            $update = $pdo->prepare(
                'UPDATE funding_requests SET amount = ?, description = ?, status = ?
                 WHERE id = ?'
            );
            $update->execute([
                $amount,
                $currency . ' funding for the next phase of the startup plan and operations.',
                $status,
                (int) $requestId,
            ]);
        }
    }

    foreach ([
        ['demo.investor1@example.test', 'demo.startup2@example.test', '300000.00', 'approved'],
        ['demo.investor2@example.test', 'demo.startup3@example.test', '500000.00', 'completed'],
    ] as [$investorEmail, $startupEmail, $amount, $status]) {
        $investorId = $investors[$investorEmail]['investor_id'];
        $startupId = $startups[$startupEmail]['startup_id'];
        $find = $pdo->prepare(
            'SELECT id FROM investments
             WHERE investor_id = ? AND startup_id = ? AND amount = ?
             LIMIT 1'
        );
        $find->execute([$investorId, $startupId, $amount]);
        if ($find->fetchColumn() === false) {
            $insert = $pdo->prepare(
                'INSERT INTO investments (investor_id, startup_id, amount, status)
                 VALUES (?, ?, ?, ?)'
            );
            $insert->execute([$investorId, $startupId, $amount, $status]);
        }
    }

    $acceptedMatchId = $matchIds['accepted-connection'];
    $acceptedStartupUserId = $startups['demo.startup2@example.test']['user_id'];
    $acceptedInvestorUserId = $investors['demo.investor1@example.test']['user_id'];
    $conversationId = (new Conversation())->createForAcceptedMatch($acceptedMatchId);

    foreach ([
        [
            'key' => 'accepted-startup-message',
            'sender_id' => $acceptedStartupUserId,
            'recipient_id' => $acceptedInvestorUserId,
            'body' => 'Thank you for accepting. I can share our pilot outcomes and expansion budget this week.',
            'read' => true,
        ],
        [
            'key' => 'accepted-investor-message',
            'sender_id' => $acceptedInvestorUserId,
            'recipient_id' => $acceptedStartupUserId,
            'body' => 'Thanks for the introduction. Please send the school pilot summary and current unit economics.',
            'read' => false,
        ],
    ] as $message) {
        $tracked = trackedId($pdo, $message['key']);
        if ($tracked === null) {
            $insert = $pdo->prepare(
                'INSERT INTO messages
                 (conversation_id, sender_id, recipient_id, body, read_at)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([
                $conversationId,
                $message['sender_id'],
                $message['recipient_id'],
                $message['body'],
                $message['read'] ? $now : null,
            ]);
            markTracked(
                $pdo,
                $message['key'],
                'message',
                (int) $pdo->lastInsertId()
            );
        }
    }

    $pdo->prepare(
        'UPDATE conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = ?'
    )->execute([$conversationId]);

    $notifications = [
        [
            'key' => 'pending-request-notification',
            'user_id' => $investors['demo.investor1@example.test']['user_id'],
            'title' => 'New connection request',
            'body' => 'Blue Nile AgriTech wants to connect with you.',
            'type' => 'connection_request',
            'related_id' => $matchIds['pending-request'],
            'read' => false,
        ],
        [
            'key' => 'accepted-startup-notification',
            'user_id' => $acceptedStartupUserId,
            'title' => 'Connection accepted',
            'body' => 'Rift Valley Impact Partners accepted your connection request.',
            'type' => 'connection_accepted',
            'related_id' => $acceptedMatchId,
            'read' => true,
        ],
        [
            'key' => 'declined-startup-notification',
            'user_id' => $startups['demo.startup3@example.test']['user_id'],
            'title' => 'Connection request declined',
            'body' => 'Addis Frontier Ventures declined your connection request.',
            'type' => 'connection_declined',
            'related_id' => $matchIds['declined-connection'],
            'read' => false,
        ],
        [
            'key' => 'unread-demo-message-notification',
            'user_id' => $acceptedStartupUserId,
            'title' => 'New message',
            'body' => 'Sara Mekonnen sent you a message.',
            'type' => 'new_message',
            'related_id' => $conversationId,
            'read' => false,
        ],
    ];

    foreach ($notifications as $notification) {
        if (trackedId($pdo, $notification['key']) !== null) {
            continue;
        }
        $insert = $pdo->prepare(
            'INSERT INTO notifications
             (user_id, title, body, notification_type, related_type,
              related_id, action_url, is_read, read_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $isRead = $notification['read'] ? 1 : 0;
        $insert->execute([
            $notification['user_id'],
            $notification['title'],
            $notification['body'],
            $notification['type'],
            $notification['type'] === 'new_message' ? 'conversation' : 'match',
            $notification['related_id'],
            $notification['type'] === 'new_message'
                ? '/pages/messages/conversation.html?conversation=' . $conversationId
                : '/pages/matching/index.html',
            $isRead,
            $notification['read'] ? $now : null,
        ]);
        markTracked(
            $pdo,
            $notification['key'],
            'notification',
            (int) $pdo->lastInsertId()
        );
    }

    $documents = [
        [
            'key' => 'blue-nile-pitch-deck',
            'email' => 'demo.startup1@example.test',
            'title' => 'Blue Nile AgriTech - Pitch Deck.pdf',
            'filename' => 'demo-blue-nile-agritech-pitch.pdf',
            'lines' => [
                'Seed-stage farmer services in Ethiopia',
                'Climate-smart inputs and market information',
                'Funding request: ETB 750,000',
                'This sample document is for local platform demonstration only.',
            ],
        ],
        [
            'key' => 'lemat-supporting-plan',
            'email' => 'demo.startup2@example.test',
            'title' => 'Lemat Learning - Pilot Summary.pdf',
            'filename' => 'demo-lemat-learning-pilot.pdf',
            'lines' => [
                'Localized, low-bandwidth secondary learning',
                'Teacher tools and Ethiopian-language lessons',
                'Funding request: ETB 450,000',
                'This sample document is for local platform demonstration only.',
            ],
        ],
        [
            'key' => 'walia-pitch-deck',
            'email' => 'demo.startup3@example.test',
            'title' => 'Walia Solar Works - Pitch Deck.pdf',
            'filename' => 'demo-walia-solar-pitch.pdf',
            'lines' => [
                'Productive-use solar for Ethiopian communities',
                'Local installation and maintenance network',
                'Funding request: ETB 1,200,000',
                'This sample document is for local platform demonstration only.',
            ],
        ],
    ];
    foreach ($documents as $document) {
        $filePath = $documentDirectory . DIRECTORY_SEPARATOR . $document['filename'];
        $pdf = demoPdf($document['title'], $document['lines']);
        if (!is_file($filePath) || file_get_contents($filePath) !== $pdf) {
            if (file_put_contents($filePath, $pdf, LOCK_EX) === false) {
                throw new RuntimeException('Unable to write demo PDF: ' . $document['filename']);
            }
        }

        $userId = $startups[$document['email']]['user_id'];
        $find = $pdo->prepare(
            'SELECT id FROM documents WHERE user_id = ? AND title = ? LIMIT 1'
        );
        $find->execute([$userId, $document['title']]);
        $documentId = $find->fetchColumn();
        if ($documentId === false) {
            $insert = $pdo->prepare(
                'INSERT INTO documents (user_id, title, file_path, file_type)
                 VALUES (?, ?, ?, ?)'
            );
            $insert->execute([
                $userId,
                $document['title'],
                'storage/documents/' . $document['filename'],
                'application/pdf',
            ]);
        } else {
            $update = $pdo->prepare(
                'UPDATE documents SET file_path = ?, file_type = ?
                 WHERE id = ? AND user_id = ?'
            );
            $update->execute([
                'storage/documents/' . $document['filename'],
                'application/pdf',
                (int) $documentId,
                $userId,
            ]);
        }
    }

    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

echo "Demo data seeded or refreshed. Existing business records were not deleted.\n";
echo "Existing active admin accounts preserved: " . $existingAdminCount . "\n";
echo "Demo startup accounts: " . count($startups) . "\n";
echo "Demo investor accounts: " . count($investors) . "\n";
echo "Seeded match states: " . implode(', ', array_column($matchPairs, 'status')) . "\n";
