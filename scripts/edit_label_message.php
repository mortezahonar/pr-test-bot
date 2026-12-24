<?php

declare(strict_types=1);

/**
 * Edit one label message in the label-reference topic and append a link.
 *
 * Telegram Bot API has no getMessage(), so the current text cannot be read
 * back. By default the script refuses to guess the existing text; pass
 * --rebuild to reconstruct it from data/label_reference.json (name,
 * description and the GitHub search link), then the extra link is appended.
 *
 * Usage:
 *   php scripts/edit_label_message.php \
 *     --message-id 3700 \
 *     --link-url https://t.me/Joomla_PR_test/4142 \
 *     --link-text "راهنمای کامل لیبل‌ها" \
 *     --rebuild
 */

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/Log.php';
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

$options = getopt('', ['message-id:', 'link-url:', 'link-text:', 'rebuild', 'text:']);

$messageId = (int) ($options['message-id'] ?? 0);
$linkUrl = (string) ($options['link-url'] ?? '');
$linkText = (string) ($options['link-text'] ?? 'راهنمای کامل لیبل‌ها');
$rebuild = isset($options['rebuild']);
$providedText = isset($options['text']) ? (string) $options['text'] : '';

if ($messageId < 1) {
    throw new RuntimeException('--message-id is required.');
}

if ($linkUrl === '') {
    throw new RuntimeException('--link-url is required.');
}

$base = null;

if ($providedText !== '') {
    $base = $providedText;
} elseif ($rebuild) {
    $label = null;

    foreach ($reference['labels'] as $candidate) {
        if ((int) ($candidate['telegram_message_id'] ?? 0) === $messageId) {
            $label = $candidate;
            break;
        }
    }

    if ($label === null) {
        throw new RuntimeException("No label with telegram_message_id={$messageId}.");
    }

    $name = (string) ($label['name'] ?? '');
    $description = (string) ($label['description_fa'] ?? '');

    if ($name === '' || $description === '') {
        throw new RuntimeException('Label name/description is missing; pass --text instead.');
    }

    $base = '<b>' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</b>'
        . "\n\n" . htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . "\n\n<a href=\"" . htmlspecialchars(labelSearchUrl($name), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . "\">PRهای باز با این لیبل</a>";
} else {
    throw new RuntimeException(
        'Refusing to overwrite without the current text. Pass --text or --rebuild '
        . '(--rebuild reconstructs from data/label_reference.json).'
    );
}

$text = rtrim($base)
    . "\n\n<a href=\"" . htmlspecialchars($linkUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
    . htmlspecialchars($linkText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';

$telegram = new Telegram((string) $config['bot_token'], new TelegramRateLimit());

try {
    $telegram->editMessageText((string) $config['chat_id'], $messageId, $text);
    fwrite(STDOUT, "label message {$messageId} updated\n");
} catch (TelegramApiException $exception) {
    if ($exception->reason === 'topic_not_modified') {
        fwrite(STDOUT, "label message {$messageId} unchanged\n");

        return;
    }

    fwrite(STDERR, 'edit failed: ' . $exception->getMessage() . "\n");
    exit(1);
}

function labelSearchUrl(string $label): string
{
    $simple = preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $label) === 1;
    $encoded = $simple ? rawurlencode($label) : '%22' . urlencode($label) . '%22';

    return 'https://github.com/joomla/joomla-cms/pulls?q=is%3Apr+state%3Aopen+label%3A' . $encoded;
}