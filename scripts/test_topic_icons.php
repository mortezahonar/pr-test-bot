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
$threadId = 4952;

try {
    $topic = $telegram->call('getForumTopic', [
        'chat_id' => $chatId,
        'message_thread_id' => $threadId,
    ]);
    fwrite(STDOUT, "getForumTopic {$threadId}: " . json_encode($topic) . "\n");

    $name = (string) ($topic['name'] ?? '');

    if (str_starts_with($name, 'تست آیکون')) {
        $telegram->call('deleteForumTopic', [
            'chat_id' => $chatId,
            'message_thread_id' => $threadId,
        ]);
        fwrite(STDOUT, "deleted thread={$threadId}\n");
    } else {
        fwrite(STDOUT, "thread={$threadId} is not a test topic: {$name}\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, "getForumTopic {$threadId} failed: " . $e->getMessage() . "\n");
    exit(1);
}