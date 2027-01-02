<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Matching/MatchingSettings.php';
require_once __DIR__ . '/../src/Matching/MatchingService.php';

use App\Matching\MatchingSettings;
use App\Matching\MatchingService;

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$lost = [
    'category_id' => 1,
    'item_name' => 'Samsung Galaxy A15',
    'brand_model' => 'Samsung A15',
    'colour' => 'Black',
    'distinctive_features' => 'Cracked screen at top right',
    'description' => 'Black Samsung phone with cracked screen',
    'location' => 'RUCU Library',
    'incident_date' => '2026-12-10',
    'approximate_time' => '10:30:00',
    'ownership_clue' => 'Private secret that must never be used',
];

$found = [
    'category_id' => 1,
    'item_name' => 'Samsung Galaxy A15 phone',
    'brand_model' => 'Samsung A15',
    'colour' => 'Black',
    'distinctive_features' => 'Cracked screen top right corner',
    'description' => 'Samsung phone black with a cracked screen',
    'location' => 'RUCU Library',
    'incident_date' => '2026-12-11',
    'approximate_time' => '10:45:00',
    'ownership_clue' => 'A different secret',
];

$result = MatchingService::score($lost, $found);
expect($result['score'] > 70.0, 'Similar reports should receive a strong score.');
expect($result['score'] <= 100.0, 'Score must not exceed 100.');
expect($result['reasons'] !== [], 'A possible match should include explanations.');

$reverseResult = MatchingService::score($found, $lost);
expect(
    $reverseResult['score'] === $result['score'],
    'Matching scores should be symmetric regardless of report order.'
);

$sparseResult = MatchingService::score(
    ['category_id' => 1],
    ['category_id' => 1]
);
expect(
    $sparseResult['score'] === 5.0,
    'Missing optional attributes must not inflate the matching score.'
);

$otherCategory = $found;
$otherCategory['category_id'] = 2;
$rejected = MatchingService::score($lost, $otherCategory);
expect($rejected['score'] === 0.0, 'Different categories must not match.');

$withoutSecret = $lost;
unset($withoutSecret['ownership_clue']);
$withoutSecretResult = MatchingService::score($withoutSecret, $found);
expect(
    $withoutSecretResult['score'] === $result['score'],
    'Ownership clues must not affect matching scores.'
);


// RUCU scenario: Juma reports a black calculator lost at Hall E; Roju reports
// finding a similar calculator. The hidden X mark remains an Officer-only clue.
$jumaLost = [
    'category_id' => 2,
    'item_name' => 'Scientific calculator',
    'description' => 'Black calculator lost after a test at Hall E.',
    'colour' => 'Black',
    'location' => 'Hall E',
    'incident_date' => '2026-12-10',
    'approximate_time' => '11:00:00',
    'ownership_clue' => 'Alama ya X upande wa nyuma wa calculator.',
];

$rojuFound = [
    'category_id' => 2,
    'item_name' => 'Calculator',
    'description' => 'Black calculator found at Hall E after a test.',
    'colour' => 'Black',
    'location' => 'Hall E',
    'incident_date' => '2026-12-10',
    'approximate_time' => '11:10:00',
];

$calculatorMatch = MatchingService::score($jumaLost, $rojuFound);
expect(
    $calculatorMatch['score'] >= 30.0,
    'Juma and Roju calculator reports should produce a possible match.'
);
expect(
    !str_contains(implode(' ', $calculatorMatch['reasons']), 'X'),
    'The private X mark must never appear in matching explanations.'
);

$jumaWithDifferentSecret = $jumaLost;
$jumaWithDifferentSecret['ownership_clue'] = 'Alama nyingine ya siri.';
$differentSecretMatch = MatchingService::score($jumaWithDifferentSecret, $rojuFound);
expect(
    $differentSecretMatch['score'] === $calculatorMatch['score'],
    'Changing the secret X mark must not change the matching score.'
);

$crossGroupLost = $lost;
$crossGroupFound = $found;
$crossGroupLost['platform_group_id'] = 3;
$crossGroupFound['platform_group_id'] = 18;
$crossGroupMatch = MatchingService::score($crossGroupLost, $crossGroupFound);
expect(
    $crossGroupMatch['score'] === $result['score'],
    'Reports from different platform groups must remain eligible for cross-group matching.'
);

// Bilingual RUCU scenario: "simu nyeusi" and "black phone" should normalize together.
$swahiliLost = [
    'category_id' => 3,
    'item_name' => 'Simu nyeusi',
    'description' => 'Simu yangu nyeusi imepotea karibu na maktaba.',
    'colour' => 'Nyeusi',
    'location' => 'RUCU Library',
    'incident_date' => '2026-12-10',
    'approximate_time' => '09:10:00',
];
$englishFound = [
    'category_id' => 3,
    'item_name' => 'Black phone',
    'description' => 'Black mobile phone found near library.',
    'colour' => 'Black',
    'location' => 'RUCU Library',
    'incident_date' => '2026-12-10',
    'approximate_time' => '09:20:00',
];
$bilingualMatch = MatchingService::score($swahiliLost, $englishFound);
expect(
    $bilingualMatch['score'] >= 60.0,
    'Common Swahili and English item terms should produce a strong bilingual match.'
);

$shortReport = ['category_id' => 4, 'item_name' => 'Black laptop'];
$longReport = [
    'category_id' => 4,
    'item_name' => 'Laptop',
    'description' => 'A black laptop was found outside the university library yesterday.',
];
$shortLongMatch = MatchingService::score($shortReport, $longReport);
expect(
    $shortLongMatch['score'] > 20.0,
    'Containment similarity should recognize meaningful overlap in short and long reports.'
);

$nearTime = $swahiliLost;
$nearTime['approximate_time'] = '09:15:00';
$farTime = $swahiliLost;
$farTime['approximate_time'] = '16:00:00';
$nearTimeScore = MatchingService::score($swahiliLost, $nearTime)['score'];
$farTimeScore = MatchingService::score($swahiliLost, $farTime)['score'];
expect(
    $nearTimeScore > $farTimeScore,
    'Times close to each other should score higher than distant times.'
);


$customSettings = MatchingSettings::defaults();
$customSettings['weights']['item_name'] = 25.0;
$customSettings['weights']['description'] = 5.0;
$customWeighted = MatchingService::score($lost, $found, $customSettings);
expect(
    $customWeighted['score'] !== $result['score'],
    'Changing a valid scoring weight must change the calculated score.'
);

$invalidSettings = MatchingSettings::defaults();
$invalidSettings['weights']['item_name'] = 30.0;
$invalidRejected = false;
try {
    MatchingSettings::validate($invalidSettings);
} catch (InvalidArgumentException $exception) {
    $invalidRejected = true;
}
expect($invalidRejected, 'Scoring weights that do not total 100 must be rejected.');

// HTTP JSON decoding leaves nested objects as stdClass; the validator must accept that shape.
$jsonSettings = MatchingSettings::defaults();
$jsonSettings['weights'] = (object) $jsonSettings['weights'];
$jsonSettingsAccepted = MatchingSettings::validate($jsonSettings);
expect(
    $jsonSettingsAccepted['weights']['item_name'] === 20.0,
    'Matching settings must validate nested weights decoded from a JSON object.'
);

$invalidWindow = MatchingSettings::defaults();
$invalidWindow['candidate_window_days'] = 500;
$windowRejected = false;
try {
    MatchingSettings::validate($invalidWindow);
} catch (InvalidArgumentException $exception) {
    $windowRejected = true;
}
expect($windowRejected, 'Candidate windows above the safe maximum must be rejected.');

echo "MatchingService tests passed.\n";
