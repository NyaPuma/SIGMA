<?php

namespace Tests\Fixtures\Datasets;

class TicketPriorityDataset
{
    public static function priorities(): array
    {
        return [
            'low priority' => ['low'],
            'medium priority' => ['medium'],
            'high priority' => ['high'],
        ];
    }

    public static function prioritiesWithNormalization(): array
    {
        return [
            'low (normalized)' => ['low'],
            'medium (normalized)' => ['medium'],
            'high (normalized)' => ['high'],
            'low (alternative)' => ['medium'], // normalized to the medium priority
        ];
    }

    public static function invalidPriorities(): array
    {
        return [
            'urgent' => ['urgent'],
            'critical' => ['critical'],
            'empty' => [''],
            'null' => [null],
        ];
    }
}
