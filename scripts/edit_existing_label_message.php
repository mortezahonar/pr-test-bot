<?php

declare(strict_types=1);

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/LabelColorIcon.php';
require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/TelegramMessageFormatter.php';
require __DIR__ . '/../src/TelegramSender.php';
require __DIR__ . '/../src/Telegram.php';
require __DIR__ . '/../src/TelegramApiException.php';
require __DIR__ . '/../src/TelegramRateLimit.php';

$payloadJson = $argv[1] ?? (string) (getenv('PAYLOAD') ?? '');
$payload = json_decode($payloadJson, true);

if (!is_array($payload)) {
    fwrite(STDERR, "invalid payload\n");
    exit(2);
}

$url = (string) ($payload['url'] ?? '');
$label = (string) ($payload['label'] ?? '');
$actor = (string) ($payload['actor'] ?? '');
$event = (string) ($payload['event'] ?? 'labeled');

if ($url === '' || $label === '' || $actor === '') {
    fwrite(STDERR, "payload needs url, label and actor\n");
    exit(2);
}

if (!preg_match('#/(\d+)/?$#', $url, $matches)) {
    fwrite(STDERR, "could not read message id from url\n");
    exit(2);
}

$messageId = (int) $matches[1];
$chatId = (string) (getenv('PR_CHAT_ID') ?? '');
$token = (string) (getenv('PR_BOT_TOKEN') ?? '');

if ($chatId === '' || $token === '') {
    fwrite(STDERR, "missing Telegram credentials\n");
    exit(2);
}

$headers = [
    'Accept'     => 'application/vnd.github+json',
    'User-Agent' => 'pr-test-bot-label-edit',
];

$githubToken = (string) (getenv('GITHUB_TOKEN') ?? '');

if ($githubToken !== '') {
    $headers['Authorization'] = 'Bearer ' . $githubToken;
}

$colorResponse = Http::json(
    'GET',
    'https://api.github.com/repos/joomla/joomla-cms/labels/' . rawurlencode($label),
    $headers
);

if ($colorResponse['status'] !== 200 || !is_array($colorResponse['json']) || !isset($colorResponse['json']['color'])) {
    fwrite(STDERR, 'could not read label color for ' . $label . "\n");
    exit(1);
}

$color = ltrim((string) $colorResponse['json']['color'], '#');

$reference = json_decode((string) file_get_contents(__DIR__ . '/../data/label_reference.json'), true);
$links = [];

foreach ((array) ($reference['labels'] ?? []) as $entry) {
    $name = (string) ($entry['name'] ?? '');
    $telegramUrl = (string) ($entry['telegram_url'] ?? '');

    if ($name !== '' && $telegramUrl !== '') {
        $links[$name] = $telegramUrl;
    }
}

$href = $links[$label] ?? 'https://github.com/joomla/joomla-cms/pulls?q=is%3Apr+state%3Aopen+label%3A' . (
    preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $label) === 1
        ? rawurlencode($label)
        : '%22' . urlencode($label) . '%22'
);

$icon = LabelColorIcon::forHex($color);
$colored = $icon . ' <mark>'
    . '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
    . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    . '</a></mark> ' . $icon;

$verb = $event === 'unlabeled' ? 'حذف شد' : 'اضافه شد';
$actorHtml = htmlspecialchars($actor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$text = Persian::rtl(
    "برچسب «{$colored}» توسط <a href=\"https://github.com/{$actorHtml}\">{$actorHtml}</a> {$verb}"
);

$telegram = new Telegram($token, new TelegramRateLimit());

try {
    $telegram->editMessageText($chatId, $messageId, $text);
    fwrite(STDOUT, "edited message {$messageId} for label {$label}\n");
} catch (TelegramApiException $e) {
    fwrite(STDERR, 'edit failed: ' . $e->getMessage() . "\n");
    exit(1);
} catch (Throwable $e) {
    $message = str_replace($token, '***', $e->getMessage());
    fwrite(STDERR, 'edit failed (' . get_class($e) . '): ' . $message . "\n");
    exit(1);
}