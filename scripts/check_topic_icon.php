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

// Check which emojis are available in the topic icon sticker set.
$stickers = $telegram->getForumTopicIconStickers();
$available = [];
foreach ($stickers as $sticker) {
    $emoji = (string) ($sticker['emoji'] ?? '');
    $id = (string) ($sticker['custom_emoji_id'] ?? '');
    if ($emoji !== '' && $id !== '') {
        $available[$emoji] = $id;
    }
}

$needed = ['🧪', '🔬', '✅', '🗂️', '📁', '📂', '📋', '🔒', '❌', '🚫', '⛔', '🔴', '🟡', '🟢', '🔵', '🟣', '⬛', '⬜'];
foreach ($needed as $emoji) {
    if (isset($available[$emoji])) {
        fwrite(STDOUT, "OK: $emoji is available (id: {$available[$emoji]})\n");
    } else {
        fwrite(STDERR, "MISSING: $emoji is NOT in the sticker set\n");
    }
}

fwrite(STDOUT, "\nAll available emojis:\n");
foreach (array_keys($available) as $emoji) {
    fwrite(STDOUT, "  $emoji\n");
}

// Check topic state for 49077 (topic 3944).
$topic = $store->loadTopic(49077);
if ($topic !== null) {
    fwrite(STDOUT, "Topic 49077 (thread 3944): topic_icon=" . ($topic['topic_icon'] ?? 'null') . "\n");
} else {
    fwrite(STDERR, "Topic 49077 not found in state.\n");
}

exit(0);