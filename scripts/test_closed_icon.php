<?php
declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/Telegram.php';
require __DIR__ . '/../src/Store.php';
require __DIR__ . '/../src/TopicIcon.php';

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

// Use a closed PR topic: 48590, thread_id 259
$prNumber = 48590;
$threadId = 259;

// Step 1: Reset icon to test tube (🧪) to simulate "before close"
$topic = $store->loadTopic($prNumber);
if ($topic === null) {
    fwrite(STDERR, "Topic $prNumber not found.\n");
    exit(1);
}
$topic['topic_icon'] = '🧪';
$store->saveTopic($prNumber, $topic);
fwrite(STDOUT, "Step 1: Reset topic $prNumber icon to 🧪\n");

// Step 2: Simulate closed PR and sync icon
$pull = ['merged' => false, 'state' => 'closed', 'labels' => [['name' => 'bug']]];
$computedEmoji = TopicIcon::emoji($pull);
fwrite(STDOUT, "Step 2: Computed emoji for closed PR: $computedEmoji\n");

// Step 3: Sync icon via Telegram API
try {
    $result = $telegram->editForumTopicIconByEmoji($chatId, $threadId, $computedEmoji);
    $topic['topic_icon'] = $computedEmoji;
    $store->saveTopic($prNumber, $topic);
    fwrite(STDOUT, "Step 3: Changed topic $threadId icon to $computedEmoji ✅\n");
} catch (Throwable $e) {
    fwrite(STDERR, "Step 3: Failed: " . $e->getMessage() . "\n");
    exit(1);
}
