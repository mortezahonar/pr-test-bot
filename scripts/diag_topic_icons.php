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

$telegram = new Telegram((string) $config['bot_token'], new TelegramRateLimit());

foreach ($telegram->getForumTopicIconStickers() as $sticker) {
    fwrite(STDOUT, ($sticker['emoji'] ?? '?') . "\t" . ($sticker['custom_emoji_id'] ?? '') . "\n");
}