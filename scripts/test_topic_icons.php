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
    fwrite(STDERR, "Missing Telegram runtime configuration.\n");
    exit(1);
}

$telegram = new Telegram($token, new TelegramRateLimit());
$deleted = 0;
$failed = 0;

foreach ([4949, 4950, 4951] as $threadId) {
    try {
        $telegram->call('deleteForumTopic', [
            'chat_id' => $chatId,
            'message_thread_id' => $threadId,
        ]);
        fwrite(STDOUT, "deleted thread={$threadId}\n");
        $deleted++;
    } catch (Throwable $e) {
        fwrite(STDERR, "delete failed thread={$threadId}: " . $e->getMessage() . "\n");
        $failed++;
    }
}

fwrite(STDOUT, "cleanup completed: deleted={$deleted} failed={$failed}\n");

if ($failed > 0) {
    exit(1);
}