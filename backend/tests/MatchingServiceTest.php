<?php

require_once __DIR__ . '/../app/Services/MatchingService.php';

$service = new MatchingService();
$startup = [
    'industry' => 'technology',
    'stage' => 'seed',
    'funding_needed' => 50000,
    'location' => 'Addis Ababa',
];
$investor = [
    'preferred_industries' => ['technology'],
    'preferred_stages' => ['seed'],
    'investment_range_min' => 25000,
    'investment_range_max' => 100000,
    'preferred_locations' => ['Addis Ababa'],
    'investment_interests' => '',
];

$assert = static function ($condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS $message\n";
};

$perfect = $service->calculateCompatibility($startup, $investor);
$assert($perfect['score'] === 100.0, 'Perfect profile compatibility scores 100%.');

$mismatch = $service->calculateCompatibility(
    array_merge($startup, ['industry' => 'agriculture']),
    $investor
);
$assert(
    $mismatch['industry_score'] === 0.0 && $mismatch['score'] === 65.0,
    'Industry mismatch removes exactly the 35% industry weight.'
);

$nearStage = $service->calculateCompatibility(
    array_merge($startup, ['stage' => 'growth']),
    $investor
);
$assert(
    $nearStage['stage_score'] === 40.0 &&
        $nearStage['score'] === 82.0,
    'Stage distance reduces the 30% stage contribution.'
);

$outsideRange = $service->calculateCompatibility(
    array_merge($startup, ['funding_needed' => 200000]),
    $investor
);
$assert(
    $outsideRange['investment_score'] === 50.0 &&
        $outsideRange['score'] === 90.0,
    'Funding outside the investor range receives a proportional score.'
);

$locationMismatch = $service->calculateCompatibility(
    array_merge($startup, ['location' => 'Hawassa']),
    $investor
);
$assert(
    $locationMismatch['location_score'] === 0.0 &&
        $locationMismatch['score'] === 85.0,
    'Location mismatch removes exactly the 15% location weight.'
);

$interestMatch = $service->calculateCompatibility(
    array_merge($startup, ['industry' => 'finance']),
    array_merge($investor, [
        'preferred_industries' => [],
        'investment_interests' => 'FinTech and banking',
    ])
);
$assert(
    $interestMatch['industry_score'] === 85.0,
    'Industry interests recognize a supported sector term.'
);

$categoryAliasMatch = $service->calculateCompatibility(
    array_merge($startup, ['industry' => 'Climate and Energy']),
    array_merge($investor, ['preferred_industries' => ['climate-energy']])
);
$assert(
    $categoryAliasMatch['industry_score'] === 100.0,
    'Startup industry labels map to supported investor preference categories.'
);

$customWeights = new MatchingService(['weights' => [
    'industry' => 40,
    'stage' => 25,
    'investment' => 20,
    'location' => 15,
]]);
$customMismatch = $customWeights->calculateCompatibility(
    array_merge($startup, ['industry' => 'agriculture']),
    $investor
);
$assert(
    $customMismatch['score'] === 60.0,
    'Configured weights change the total score without changing criteria.'
);

$missing = $service->calculateCompatibility([], []);
$assert(
    $missing['score'] === 0.0 &&
        count($missing['reasons']) === 4,
    'Missing profile data earns no compatibility and returns explanations.'
);

try {
    new MatchingService(['weights' => [
        'industry' => 35,
        'stage' => 30,
        'investment' => 20,
        'location' => 10,
    ]]);
    throw new RuntimeException('Invalid weights should have been rejected.');
} catch (InvalidArgumentException $error) {
    echo "PASS Invalid matching weights are rejected.\n";
}
echo "\nAll MatchingService tests passed!\n";