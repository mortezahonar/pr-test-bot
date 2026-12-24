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
$skipped = 0;

for ($threadId = 4940; $threadId <= 4960; $threadId++) {
    try {
        $topic = $telegram->call('getForumTopic', [
            'chat_id' => $chatId,
            'message_thread_id' => $threadId,
        ]);
    } catch (TelegramApiException) {
        continue;
    }

    $name = (string) ($topic['name'] ?? '');

    if (!str_starts_with($name, 'تست آیکون')) {
        $skipped++;
        continue;
    }

    $emoji = match (true) {
        str_contains($name, 'RTC') => '🔬',
        str_contains($name, 'ادغام') => '✅',
        default => '🧪',
    };

    try {
        $telegram->editForumTopicIconByEmoji($chatId, $threadId, $emoji);
        fwrite(STDOUT, "no-op ok: {$name} thread={$threadId} icon={$emoji}\n");
    } catch (Throwable $e) {
        fwrite(STDERR, "no-op failed: {$name} thread={$threadId}: " . $e->getMessage() . "\n");
        exit(1);
    }

    try {
        $telegram->call('deleteForumTopic', [
            'chat_id' => $chatId,
            'message_thread_id' => $threadId,
        ]);
        fwrite(STDOUT, "deleted: {$name} thread={$threadId}\n");
        $deleted++;
    } catch (Throwable $e) {
        fwrite(STDERR, "delete failed: {$name} thread={$threadId}: " . $e->getMessage() . "\n");
        exit(1);
    }
}

fwrite(STDOUT, "cleanup completed: deleted={$deleted} skipped={$skipped}\n");