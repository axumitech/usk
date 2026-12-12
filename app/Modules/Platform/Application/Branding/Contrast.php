<?php

namespace App\Modules\Platform\Application\Branding;

/** Rapport de contraste WCAG 2 entre deux couleurs #rrggbb (1 à 21). */
final class Contrast
{
    public static function ratio(string $first, string $second): float
    {
        [$a, $b] = [self::luminance($first), self::luminance($second)];

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        $channel = function (int $offset) use ($hex): float {
            $value = hexdec(substr($hex, $offset, 2)) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(0) + 0.7152 * $channel(2) + 0.0722 * $channel(4);
    }
}
