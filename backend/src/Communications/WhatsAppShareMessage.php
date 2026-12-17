<?php
declare(strict_types=1);

namespace App\\Communications;

final class WhatsAppShareMessage
{
    /**
     * Build a public-safe message for a member to share with university groups.
     *
     * @param array<string, string> $report
     */
    public static function build(array $report): string
    {
        $type = ($report['report_type'] ?? '') === 'lost' ? 'KITU KIMEPOTEA' : 'KITU KIMEPATIKANA';
        $name = trim($report['item_name'] ?? '');
        $description = trim($report['description'] ?? '');
        $location = trim($report['location'] ?? '');
        $date = trim($report['incident_date'] ?? '');
        $reference = trim($report['reference_code'] ?? '');

        $lines = [
            'TAARIFA YA RUCU LOST & FOUND',
            $type,
            'Kitu: ' . $name,
            'Maelezo: ' . $description,
            'Eneo: ' . $location,
            'Tarehe: ' . $date,
            'Reference: ' . $reference,
            'Tafadhali fungua mfumo wa RUCU Lost & Found au wasiliana na Ofisi ya Lost & Found kwa uthibitisho.',
        ];

        return implode("\\n", $lines);
    }

    public static function shareUrl(string $message): string
    {
        return 'https://wa.me/?text=' . rawurlencode($message);
    }
}
