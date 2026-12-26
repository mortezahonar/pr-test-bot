<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/Telegram.php';
require __DIR__ . '/../src/Store.php';
require __DIR__ . '/../src/GitHub.php';
require __DIR__ . '/../src/TopicIcon.php';

$config = require __DIR__ . '/../config.php';
Http::$proxy = (string) $config['proxy'];

$token = (string) $config['bot_token'];
$chatId = (string) $config['chat_id'];

if ($token === '' || $chatId === '') {
    fwrite(STDERR, "Missing Telegram runtime configuration.\n");
    exit(1);
}

$telegram = new Telegram($token, new TelegramRateLimit());
$github = new GitHub((string) $config['github_token']);
$store = new Store((string) $config['state_dir']);
$topicDir = (string) $config['state_dir'] . '/topics';

$updated = 0;
$unchanged = 0;
$skipped = 0;
$failed = [];

$files = glob($topicDir . '/*/*.json') ?: [];
sort($files, SORT_STRING);

foreach ($files as $file) {
    $record = json_decode((string) file_get_contents($file), true);

    if (!is_array($record)) {
        $skipped++;
        continue;
    }

    foreach ($record as $key => $topic) {
        if (!is_array($topic)) {
            $skipped++;
            continue;
        }

        $threadId = (int) ($topic['thread_id'] ?? 0);

        if ($threadId < 1) {
            $skipped++;
            continue;
        }

        $isPr = ($topic['source_type'] ?? '') === 'pr';
        $emoji = TopicIcon::LAB;
        $prNumber = null;

        if ($isPr) {
            $prNumber = (int) $key;

            if ($prNumber < 1) {
                $url = (string) ($topic['github'] ?? $topic['source_url'] ?? '');
                $parsed = GitHub::parseTargetUrl($url);

                if ($parsed === null || ($parsed['type'] ?? '') !== 'pr') {
                    $failed[] = [
                        'thread_id' => $threadId,
                        'error' => 'cannot determine PR number',
                    ];
                    continue;
                }

                $prNumber = (int) $parsed['number'];
            }

            try {
                $emoji = TopicIcon::emoji($github->pull($prNumber));
            } catch (Throwable $e) {
                $failed[] = [
                    'thread_id' => $threadId,
                    'pr' => $prNumber,
                    'error' => $e->getMessage(),
                ];
                continue;
            }
        }

        if (($topic['topic_icon'] ?? '') === $emoji) {
            $unchanged++;
            continue;
        }

        try {
            $telegram->editForumTopicIconByEmoji($chatId, $threadId, $emoji);
            $topic['topic_icon'] = $emoji;

            if ($isPr) {
                $store->saveTopic($prNumber, $topic);
            } else {
                $store->saveTypedTopic((string) $key, $topic);
            }

            $updated++;
        } catch (Throwable $e) {
            if ($e instanceof TelegramApiException && $e->reason === 'topic_not_modified') {
                $topic['topic_icon'] = $emoji;

                if ($isPr) {
                    $store->saveTopic($prNumber, $topic);
                } else {
                    $store->saveTypedTopic((string) $key, $topic);
                }

                $unchanged++;
                continue;
            }

            $failed[] = [
                'thread_id' => $threadId,
                'error' => $e->getMessage(),
            ];
        }
    }
}

fwrite(STDOUT, 'Updated forum topic icons: ' . $updated . '; unchanged: ' . $unchanged . '; skipped: ' . $skipped . '; failed: ' . count($failed) . "\n");

if ($failed !== []) {
    fwrite(STDERR, 'Failed topic updates: ' . json_encode($failed, JSON_UNESCAPED_SLASHES) . "\n");
    exit(1);
}
