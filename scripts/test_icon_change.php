<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/Telegram.php';
require __DIR__ . '/../src/Store.php';

$config = require __DIR__ . '/../config.php';
Http::$proxy = (string) $config['proxy'];

$token = (string) $config['bot_token'];
$chatId = (string) $config['chat_id'];

if ($token === '' || $chatId === '') {
    fwrite(STDERR, "Missing bot_token or chat_id.\n");
    exit(1);
}

$telegram = new Telegram($token, new TelegramRateLimit());
$store = new Store((string) $config['state_dir']);

$threadId = 5471;
$emoji = '🔬';

try {
    $result = $telegram->editForumTopicIconByEmoji($chatId, $threadId, $emoji);
    fwrite(STDOUT, "Changed topic $threadId icon to $emoji\n");
    fwrite(STDOUT, "Result: " . var_export($result, true) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Failed: " . $e->getMessage() . "\n");
    exit(1);
}