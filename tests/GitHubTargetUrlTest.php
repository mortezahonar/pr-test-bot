<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/GitHub.php';

$cases = [
    [
        'https://github.com/joomla/joomla-cms/pull/123',
        ['type' => 'pr', 'number' => 123, 'key' => 'pr-123'],
    ],
    [
        'https://github.com/joomla/joomla-cms/issues/456',
        ['type' => 'issue', 'number' => 456, 'key' => 'issue-456'],
    ],
    [
        'https://github.com/joomla/joomla-cms/discussions/789',
        ['type' => 'discussion', 'number' => 789, 'key' => 'discussion-789'],
    ],
];

foreach ($cases as [$url, $expected]) {
    $target = GitHub::parseTargetUrl($url);

    foreach ($expected as $key => $value) {
        if (!is_array($target) || ($target[$key] ?? null) !== $value) {
            fwrite(STDERR, "FAIL: URL type detection failed for {$url}\n");
            exit(1);
        }
    }
}

if (GitHub::parseTargetUrl('https://example.com/joomla/joomla-cms/issues/1') !== null) {
    fwrite(STDERR, "FAIL: unrelated hosts must be rejected\n");
    exit(1);
}

fwrite(STDOUT, "OK: GitHub PR, issue, and discussion URL detection passed.\n");
