<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/Telegram.php';
require __DIR__ . '/../src/TopicIcon.php';

$config = require __DIR__ . '/../config.php';
Http::$proxy = (string) $config['proxy'];

$token = (string) $config['bot_token'];
$chatId = (string) $config['chat_id'];

if ($token === '' || $chatId === '') {
    fwrite(STDERR, "Missing Telegram runtime configuration.\n");
    exit(1);
}

$cases = [
    'merged + RTC' => [
        ['merged' => true, 'labels' => [['name' => 'RTC']]],
        '✅',
    ],
    'RTC' => [
        ['merged' => false, 'labels' => [['name' => 'RTC']]],
        '🔬',
    ],
    'plain' => [
        ['merged' => false, 'labels' => []],
        '🧪',
    ],
];

foreach ($cases as $name => [$pull, $expected]) {
    $actual = TopicIcon::emoji($pull);

    if ($actual !== $expected) {
        fwrite(STDERR, "mapping failed: {$name} expected {$expected} got {$actual}\n");
        exit(1);
    }

    fwrite(STDOUT, "mapping ok: {$name} -> {$expected}\n");
}

$telegram = new Telegram($token, new TelegramRateLimit());

$tests = [
    [
        'name' => 'تست آیکون RTC',
        'emoji' => '🔬',
        'text' => 'تست آیکون: با لیبل RTC، آیکون تاپیک باید میکروسکوپ (🔬) باشد. این یک پیام تست است.',
    ],
    [
        'name' => 'تست آیکون ادغام',
        'emoji' => '✅',
        'text' => 'تست آیکون: بعد از ادغام، آیکون باید تیک سبز (✅) باشد. این یک پیام تست است.',
    ],
    [
        'name' => 'تست آیکون عادی',
        'emoji' => '🧪',
        'text' => 'تست آیکون: بدون RTC و ادغام، آیکون باید لولهٔ آزمایش (🧪) باشد. این یک پیام تست است.',
    ],
];

foreach ($tests as $test) {
    $result = $telegram->createForumTopic($chatId, $test['name']);
    $threadId = (int) ($result['message_thread_id'] ?? 0);

    if ($threadId < 1) {
        fwrite(STDERR, "topic creation failed: {$test['name']}\n");
        exit(1);
    }

    $ok = $telegram->editForumTopicIconByEmoji($chatId, $threadId, $test['emoji']);
    fwrite(STDOUT, "topic: {$test['name']} thread={$threadId} icon={$test['emoji']} edited=" . ($ok ? 'yes' : 'no') . "\n");

    $telegram->sendMessage($chatId, $test['text'], $threadId);
}

fwrite(STDOUT, "topic icon test completed\n");