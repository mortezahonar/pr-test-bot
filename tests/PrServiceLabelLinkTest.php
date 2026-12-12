<?php

declare(strict_types=1);

require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/PrService.php';

$service = (new ReflectionClass(PrService::class))->newInstanceWithoutConstructor();
$labels = [
    'events' => [
        'labeled' => 'برچسب «{label}» توسط {actor} اضافه شد',
        'unlabeled' => 'برچسب «{label}» توسط {actor} حذف شد',
    ],
];
$property = new ReflectionProperty(PrService::class, 'labels');
$property->setAccessible(true);
$property->setValue($service, $labels);
$method = new ReflectionMethod(PrService::class, 'eventMessage');
$method->setAccessible(true);

$link = '<a href="https://github.com/joomla/joomla-cms/pulls?q=is%3Apr+state%3Aopen+label%3ARTC">RTC</a>';
foreach (['labeled', 'unlabeled'] as $event) {
    $message = $method->invoke($service, [
        'event' => $event,
        'login' => 'joomla-cms-bot',
        'raw' => ['label' => ['name' => 'RTC']],
    ]);

    if (!str_contains($message, $link)) {
        fwrite(STDERR, "FAIL: {$event} must link the label to the canonical GitHub search\n");
        exit(1);
    }
}

$special = $method->invoke($service, [
    'event' => 'labeled',
    'login' => 'bot',
    'raw' => ['label' => ['name' => 'Needs: review & test']],
]);
$expectedUrl = 'https://github.com/joomla/joomla-cms/pulls?q=is%3Apr+state%3Aopen+label%3A%22Needs%3A+review+%26+test%22';
if (!str_contains($special, 'Needs: review &amp; test') || !str_contains($special, $expectedUrl)) {
    fwrite(STDERR, "FAIL: special label characters must be escaped and URL-encoded\n");
    exit(1);
}

$labels['label_reference'] = [
    'links' => ['RTC' => 'https://t.me/Joomla_PR_test/9999'],
];
$property->setValue($service, $labels);
$topicLinked = $method->invoke($service, [
    'event' => 'labeled',
    'login' => 'bot',
    'raw' => ['label' => ['name' => 'RTC']],
]);
if (!str_contains($topicLinked, '<a href="https://t.me/Joomla_PR_test/9999">RTC</a>')) {
    fwrite(STDERR, "FAIL: a known label must link to its Topic reference message\n");
    exit(1);
}

fwrite(STDOUT, "OK: label links are present and safely encoded.\n");
