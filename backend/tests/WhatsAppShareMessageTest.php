<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Communications/WhatsAppShareMessage.php';

use App\Communications\WhatsAppShareMessage;

function expectShare(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$report = [
    'report_type' => 'lost',
    'item_name' => 'Samsung Galaxy A15',
    'description' => 'Simu nyeusi imepotea karibu na maktaba.',
    'location' => 'RUCU Library',
    'incident_date' => '2026-12-17',
    'reference_code' => 'LF-ABC123',
    'ownership_clue' => 'Alama ya siri nyuma ya simu',
    'custody_location' => 'Taarifa ya ndani isitumwe',
];

$message = WhatsAppShareMessage::build($report);

expectShare(str_contains($message, 'KITU KIMEPOTEA'), 'Lost reports must be labelled correctly.');
expectShare(str_contains($message, 'Samsung Galaxy A15'), 'The public item name must be included.');
expectShare(str_contains($message, 'RUCU Library'), 'The public location must be included.');
expectShare(str_contains($message, 'LF-ABC123'), 'The report reference must be included.');
expectShare(!str_contains($message, $report['ownership_clue']), 'Private ownership clues must never be shared.');
expectShare(!str_contains($message, $report['custody_location']), 'Internal custody details must never be shared.');

$shareUrl = WhatsAppShareMessage::shareUrl($message);
expectShare(
    str_starts_with($shareUrl, 'https://wa.me/?text='),
    'Share URL must use the WhatsApp click-to-chat format.'
);
expectShare(
    rawurldecode(substr($shareUrl, strlen('https://wa.me/?text='))) === $message,
    'Share URL must preserve the complete message.'
);

echo "WhatsAppShareMessage tests passed.\n";
