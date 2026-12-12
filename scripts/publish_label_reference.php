<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/Telegram.php';

$config = require __DIR__ . '/../config.php';
$referencePath = __DIR__ . '/../data/label_reference.json';
$reference = json_decode((string) file_get_contents($referencePath), true);

if (!is_array($reference) || !is_array($reference['labels'] ?? null)) {
    throw new RuntimeException('Invalid label reference data.');
}

$token = (string) ($config['bot_token'] ?? '');
$chatId = (string) ($config['chat_id'] ?? '');
if ($token === '' || $chatId === '') {
    throw new RuntimeException('Missing Telegram configuration.');
}

$topicId = 3101;
$telegram = new Telegram($token, new TelegramRateLimit());

if (in_array('--update', $argv ?? [], true)) {
    $updated = 0;
    foreach ($reference['labels'] as $label) {
        $name = (string) ($label['name'] ?? '');
        $description = (string) ($label['description_fa'] ?? '');
        $url = (string) ($label['telegram_url'] ?? '');
        if ($name === '' || $description === '' || preg_match('#/3101/(\d+)$#', $url, $match) !== 1) {
            continue;
        }

        $githubUrl = labelSearchUrl($name);
        $text = '<b>' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</b>'
            . "\n\n" . htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . "\n\n<a href=\"" . htmlspecialchars($githubUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . "\">PRهای باز با این لیبل</a>";
        try {
            $telegram->editMessageText($chatId, (int) $match[1], $text);
            $updated++;
        } catch (TelegramApiException $exception) {
            if ($exception->reason !== 'topic_not_modified') {
                throw $exception;
            }
        }
    }

    fwrite(STDOUT, "label reference updated={$updated}\n");
    exit(0);
}

if (in_array('--summary', $argv ?? [], true)) {
    $parts = ['<b>راهنمای به‌روز لیبل‌های فعال PR</b>'];
    foreach ($reference['labels'] as $label) {
        $name = (string) ($label['name'] ?? '');
        $description = (string) ($label['description_fa'] ?? '');
        if ($name === '' || $description === '') {
            continue;
        }

        $githubUrl = labelSearchUrl($name);
        $parts[] = '<b>' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</b>'
            . "\n" . htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . "\n<a href=\"" . htmlspecialchars($githubUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . "\">مشاهدهٔ PRهای باز</a>";
    }

    $message = $telegram->sendMessage($chatId, implode("\n\n", $parts), $topicId);
    $messageId = (int) ($message['message_id'] ?? 0);
    if ($messageId < 1) {
        throw new RuntimeException('Telegram returned no message id.');
    }

    fwrite(STDOUT, "label reference summary published\n");
    exit(0);
}

$published = 0;
$skipped = 0;

foreach ($reference['labels'] as &$label) {
    $name = (string) ($label['name'] ?? '');
    $description = (string) ($label['description_fa'] ?? '');
    if ($name === '' || $description === '') {
        continue;
    }

    if (isset($label['telegram_url']) && (string) $label['telegram_url'] !== '') {
        $skipped++;
        continue;
    }

    $githubUrl = labelSearchUrl($name);
    $text = '<b>' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</b>'
        . "\n\n" . htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . "\n\n<a href=\"" . htmlspecialchars($githubUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . "\">PRهای باز با این لیبل</a>";

    $message = $telegram->sendMessage($chatId, $text, $topicId);
    $messageId = (int) ($message['message_id'] ?? 0);
    if ($messageId < 1) {
        throw new RuntimeException('Telegram returned no message id.');
    }

    $label['telegram_message_id'] = $messageId;
    $label['telegram_url'] = 'https://t.me/Joomla_PR_test/' . $topicId . '/' . $messageId;
    $published++;
}
unset($label);

file_put_contents(
    $referencePath,
    json_encode($reference, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n",
    LOCK_EX
);

fwrite(STDOUT, "label reference published={$published} skipped={$skipped}\n");

function labelSearchUrl(string $label): string
{
    $simple = preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $label) === 1;
    $encoded = $simple ? rawurlencode($label) : '%22' . urlencode($label) . '%22';

    return 'https://github.com/joomla/joomla-cms/pulls?q=is%3Apr+state%3Aopen+label%3A' . $encoded;
}
