<?php

declare(strict_types=1);

require __DIR__ . '/../src/TopicIcon.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$cases = [
    'merged wins over RTC' => [
        ['merged' => true, 'labels' => [['name' => 'RTC']]],
        '✅',
    ],
    'RTC label uses microscope' => [
        ['merged' => false, 'labels' => [['name' => 'RTC'], ['name' => 'bug']]],
        '🔬',
    ],
    'no RTC uses test tube' => [
        ['merged' => false, 'labels' => [['name' => 'bug']]],
        '🧪',
    ],
    'missing labels use test tube' => [
        ['merged' => false],
        '🧪',
    ],
    'non-array labels use test tube' => [
        ['merged' => false, 'labels' => 'RTC'],
        '🧪',
    ],
    'closed (not merged) uses closed folder' => [
        ['merged' => false, 'state' => 'closed', 'labels' => [['name' => 'bug']]],
        '🗂️',
    ],
    'closed wins over RTC' => [
        ['merged' => false, 'state' => 'closed', 'labels' => [['name' => 'RTC']]],
        '🗂️',
    ],
    'merged wins over closed' => [
        ['merged' => true, 'state' => 'closed', 'labels' => [['name' => 'RTC']]],
        '✅',
    ],
];

foreach ($cases as $name => [$pull, $expected]) {
    $assert(TopicIcon::emoji($pull) === $expected, 'case failed: ' . $name);
}

fwrite(STDOUT, "OK: topic icon mapping tests passed.\n");