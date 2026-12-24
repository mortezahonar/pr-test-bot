<?php

declare(strict_types=1);

/** Maps a pull request's merged/RTC state to a forum topic icon emoji. */
final class TopicIcon
{
    public const MERGED = '✅';
    public const RTC = '🔬';
    public const LAB = '🧪';

    public static function emoji(array $pull): string
    {
        if (($pull['merged'] ?? false) === true) {
            return self::MERGED;
        }

        $labels = $pull['labels'] ?? [];

        if (!is_array($labels)) {
            $labels = [];
        }

        foreach ($labels as $label) {
            if (is_array($label) && ($label['name'] ?? '') === 'RTC') {
                return self::RTC;
            }
        }

        return self::LAB;
    }
}