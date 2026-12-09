<?php

namespace App\Ingestion\Infrastructure\Media;

/**
 * A recording's length as people say it: "25 min", "3 h", "4 h 20 min".
 */
final class Duration
{
    public static function format(int $seconds): string
    {
        $minutes = intdiv($seconds + 59, 60);
        [$hours, $minutes] = [intdiv($minutes, 60), $minutes % 60];

        return match (true) {
            $hours === 0 => "{$minutes} min",
            $minutes === 0 => "{$hours} h",
            default => "{$hours} h {$minutes} min",
        };
    }
}
