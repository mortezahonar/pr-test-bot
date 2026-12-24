<?php

declare(strict_types=1);

require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/PrService.php';

$service = (new ReflectionClass(PrService::class))->newInstanceWithoutConstructor();

$labelsProperty = new ReflectionProperty(PrService::class, 'labels');
$labelsProperty->setAccessible(true);
$labelsProperty->setValue($service, [
    'events' => [
        'labeled'   => 'برچسب «{label}» توسط {actor} اضافه شد',
        'unlabeled' => 'برچسب «{label}» توسط {actor} حذف شد',
    ],
    'label_reference' => [
        'links' => [
            'bug' => 'https://t.me/Joomla_PR_test/3108',
        ],
    ],
]);

$method = new ReflectionMethod(PrService::class, 'eventMessage');
$method->setAccessible(true);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$labeled = $method->invoke($service, [
    'type'       => 'event',
    'event'      => 'labeled',
    'created_at' => '2026-01-01T00:00:00Z',
    'login'      => 'octocat',
    'raw'        => ['label' => ['name' => 'bug', 'color' => '000000']],
]);

$assert(substr_count($labeled, '⬛') === 2, 'labeled label must use a black square at both ends');
$assert(str_contains($labeled, '<mark>'), 'labeled label must keep the mark background');
$assert(str_contains($labeled, 'https://t.me/Joomla_PR_test/3108'), 'labeled label must link to its reference message');
$assert(str_contains($labeled, 'bug'), 'labeled label must keep its name');
$assert(!str_contains($labeled, 'background:#'), 'labeled label must not use an inline background');

$unlabeled = $method->invoke($service, [
    'type'       => 'event',
    'event'      => 'unlabeled',
    'created_at' => '2026-01-01T00:00:00Z',
    'login'      => 'octocat',
    'raw'        => ['label' => ['name' => 'Feature', 'color' => '0e8a16']],
]);

$assert(substr_count($unlabeled, '🟩') === 2, 'unlabeled label must use a green square at both ends');
$assert(str_contains($unlabeled, '<mark>'), 'unlabeled label must keep the mark background');
$assert(str_contains($unlabeled, 'label%3AFeature'), 'unlabeled label must fall back to a GitHub search link');
$assert(str_contains($unlabeled, 'Feature'), 'unlabeled label must keep its name');
$assert(!str_contains($unlabeled, 'background:#'), 'unlabeled label must not use an inline background');

$brown = $method->invoke($service, [
    'type'       => 'event',
    'event'      => 'labeled',
    'created_at' => '2026-01-01T00:00:00Z',
    'login'      => 'octocat',
    'raw'        => ['label' => ['name' => 'Brown', 'color' => '8b4513']],
]);

$assert(substr_count($brown, '🟫') === 2, 'labeled label must use a brown square at both ends');
$assert(str_contains($brown, '<mark>'), 'labeled label must keep the mark background');
$assert(!str_contains($brown, '🟧'), 'brown label must not use an orange square');
$assert(!str_contains($brown, 'background:#'), 'labeled label must not use an inline background');

fwrite(STDOUT, "OK: labeled events include colors, links, and fallback.\n");