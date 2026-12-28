<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/Telegram.php';

$config = require __DIR__ . '/../config.php';
Http::$proxy = (string) $config['proxy'];

$token = (string) $config['bot_token'];
$chatId = (string) $config['chat_id'];

if ($token === '' || $chatId === '') {
    fwrite(STDERR, "Missing bot_token or chat_id.\n");
    exit(1);
}

$telegram = new Telegram($token, new TelegramRateLimit());

try {
    $result = $telegram->createForumTopic($chatId, '🧪 Test Topic - Lab Icon');
    $threadId = (int) ($result['message_thread_id'] ?? 0);
    fwrite(STDOUT, "Created test topic with thread_id: $threadId\n");
    fwrite(STDOUT, "Icon: 🧪 (lab)\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to create test topic: " . $e->getMessage() . "\n");
    exit(1);
}