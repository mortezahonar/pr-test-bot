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

$threadId = 5471;

try {
    $result = $telegram->call('deleteForumTopic', [
        'chat_id' => $chatId,
        'message_thread_id' => $threadId,
    ]);
    fwrite(STDOUT, "Deleted topic $threadId. Result: " . var_export($result, true) . "\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to delete topic $threadId: " . $e->getMessage() . "\n");
    exit(1);
}
