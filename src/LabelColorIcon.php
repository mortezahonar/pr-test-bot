<?php

declare(strict_types=1);

/** Maps a GitHub label color to the closest standard colored square emoji. */
final class LabelColorIcon
{
    public static function forHex(string $hex): string
    {
        $hex = ltrim($hex, '#');

        if (strlen($hex) !== 6) {
            return '⬜';
        }

        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return $l >= 0.5 ? '⬜' : '⬛';
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match (true) {
            $max === $r => (($g - $b) / $d + ($g < $b ? 6 : 0)) * 60,
            $max === $g => (($b - $r) / $d + 2) * 60,
            default => (($r - $g) / $d + 4) * 60,
        };

        if ($s < 0.15) {
            return $l >= 0.5 ? '⬜' : '⬛';
        }

        if ($h >= 15 && $h < 45 && $l < 0.45) {
            return '🟫';
        }

        return match (true) {
            $h < 15 || $h >= 340 => '🟥',
            $h < 45 => '🟧',
            $h < 70 => '🟨',
            $h < 170 => '🟩',
            $h < 250 => '🟦',
            default => '🟪',
        };
    }
}