<?php

declare(strict_types=1);

require __DIR__ . '/src/Http.php';
require __DIR__ . '/src/Log.php';
require __DIR__ . '/src/Persian.php';
require __DIR__ . '/src/TelegramApiException.php';
require __DIR__ . '/src/TelegramRateLimit.php';
require __DIR__ . '/src/TelegramSender.php';
require __DIR__ . '/src/TelegramMessageFormatter.php';
require __DIR__ . '/src/Telegram.php';
require __DIR__ . '/src/GitHub.php';
require __DIR__ . '/src/TextGenerator.php';
require __DIR__ . '/src/Gemini.php';
require __DIR__ . '/src/OpenAiCompatible.php';
require __DIR__ . '/src/FallbackGenerator.php';
require __DIR__ . '/src/Translator.php';
require __DIR__ . '/src/Store.php';
require __DIR__ . '/src/PrJobExecutor.php';
require __DIR__ . '/src/PrService.php';

$config = require __DIR__ . '/config.php';

Http::$proxy = (string) $config['proxy'];

$stateDir = (string) $config['state_dir'];

foreach (['bot_token', 'chat_id', 'gemini_api_key'] as $required) {
    if ((string) $config[$required] === '' || str_starts_with((string) $config[$required], 'PASTE_')) {
        fwrite(STDERR, "Missing config value: {$required}\n");
        exit(1);
    }
}

$telegram = new Telegram((string) $config['bot_token'], new TelegramRateLimit());
$github = new GitHub((string) $config['github_token']);
$gemini = new Gemini((string) $config['gemini_api_key'], (string) $config['gemini_model']);

// Gemini is tried first; the stand-in provider takes over when Gemini is
// unavailable and a key for it has been configured.
$generators = [$gemini];

if ((string) $config['fallback_api_key'] !== '') {
    $generators[] = new OpenAiCompatible(
        (string) $config['fallback_api_key'],
        (string) $config['fallback_base_url'],
        (string) $config['fallback_model']
    );
}

$generator = new FallbackGenerator(...$generators);
$store = new Store($stateDir);

$systemPrompt = (string) file_get_contents(__DIR__ . '/data/translate_system.txt');
$glossary = '';
$glossaryLoaded = false;
if ((string) $config['glossary_path'] !== '' && is_file((string) $config['glossary_path'])) {
    $glossary = "دایره‌المعارف ترجمه جوملا (ترجمه‌های استاندارد — این‌ها را عیناً استفاده کن):\n\n"
        . (string) file_get_contents((string) $config['glossary_path']);
    $glossaryLoaded = true;
} elseif (is_file(__DIR__ . '/data/joomla-translation-glossary.md')) {
    $glossary = "دایره‌المعارف ترجمه جوملا (ترجمه‌های استاندارد — این‌ها را عیناً استفاده کن):\n\n"
        . (string) file_get_contents(__DIR__ . '/data/joomla-translation-glossary.md');
    $glossaryLoaded = true;
} elseif ((string) ($config['glossary_url'] ?? '') !== '') {
    $cachedGlossary = (string) $config['state_dir'] . '/glossary_cache.md';
    $response = null;
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $response = Http::json('GET', (string) $config['glossary_url'], [], null, 30);
        if ($response['status'] === 200 && is_string($response['raw']) && trim($response['raw']) !== '') {
            break;
        }
        if ($attempt < 3) {
            sleep($attempt * 2);
        }
    }
    if ($response['status'] !== 200 || !is_string($response['raw']) || trim($response['raw']) === '') {
        if (is_file($cachedGlossary) && filesize($cachedGlossary) > 0) {
            fwrite(STDERR, "Shared Joomla glossary fetch failed. Using cached version.\n");
            $glossary = "دایره‌المعارف ترجمه جوملا (ترجمه‌های استاندارد — این‌ها را عیناً استفاده کن):\n\n"
                . (string) file_get_contents($cachedGlossary);
            $glossaryLoaded = true;
        }
    } else {
        $glossary = "دایره‌المعارف ترجمه جوملا (ترجمه‌های استاندارد — این‌ها را عیناً استفاده کن):\n\n"
            . $response['raw'];
        $glossaryLoaded = true;
        @file_put_contents($cachedGlossary, $response['raw'], LOCK_EX);
    }
}

if ($glossary === '') {
    throw new RuntimeException('Shared Joomla glossary could not be loaded from any source.');
}
$labels = json_decode((string) file_get_contents(__DIR__ . '/data/labels.json'), true) ?: [];
$labelReference = json_decode((string) file_get_contents(__DIR__ . '/data/label_reference.json'), true) ?: [];
$labelLinks = [];
foreach (($labelReference['labels'] ?? []) as $label) {
    $name = (string) ($label['name'] ?? '');
    $url = (string) ($label['telegram_url'] ?? '');
    if ($name !== '' && $url !== '') {
        $labelLinks[$name] = $url;
    }
}
$labels['label_reference'] = ['links' => $labelLinks];

$translator = new Translator(
    $generator,
    $systemPrompt,
    $glossary,
    (bool) $config['link_commit_hashes'],
    static function (int $number) use ($github): ?string {
        try {
            return $github->referenceUrl($number);
        } catch (Throwable) {
            return null;
        }
    }
);
$service = new PrService($github, $translator, $store, $labels, $stateDir);

$chatId = (string) $config['chat_id'];
$jobExecutor = new PrJobExecutor($telegram, $store, $chatId);
$allowedUsers = array_map('strval', (array) $config['allowed_user_ids']);

$log = static function (string $message): void {
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n");
};

Log::$sink = $log;

$isAllowed = static function (int $userId) use ($allowedUsers): bool {
    return $allowedUsers === [] || in_array((string) $userId, $allowedUsers, true);
};

$offset = $store->getOffset();

$argv = $argv ?? [];
$once = in_array('--once', $argv, true);
$pollTimeout = $once ? 0 : 50;

if (in_array('--poll-github', $argv, true)) {
    pollGitHubTopics();
    exit(0);
}

$fileIndex = array_search('--update-file', $argv, true);

if ($fileIndex !== false && isset($argv[$fileIndex + 1])) {
    processUpdateFile((string) $argv[$fileIndex + 1], $offset);
    exit(0);
}

$jobIndex = array_search('--job', $argv, true);

if ($jobIndex !== false && isset($argv[$jobIndex + 1])) {
    $jobId = (string) $argv[$jobIndex + 1];
    $job = $store->loadPending($jobId);

    if ($job === null) {
        fwrite(STDERR, "pending job not found: {$jobId}\n");
        exit(1);
    }

    try {
        executePendingJob($jobId, $job);
        $log('job ' . $jobId . ' done');
        exit(0);
    } catch (Throwable $e) {
        $log('job error: ' . safeErrorSummary($e) . ' @ ' . $e->getFile() . ':' . $e->getLine());
        exit(1);
    }
}

$log('Bot started. mode=' . ($once ? 'once' : 'poll') . ' offset=' . $offset);

while (true) {
    try {
        $updates = $telegram->getUpdates($offset, $pollTimeout);
    } catch (Throwable $e) {
        $log('getUpdates error: ' . safeErrorSummary($e));

        if ($once) {
            exit(1);
        }

        sleep(5);
        continue;
    }

    foreach ($updates as $update) {
        $offset = (int) $update['update_id'] + 1;
        $store->setOffset($offset);

        try {
            handleUpdate($update);
        } catch (Throwable $e) {
            $log('update error: ' . safeErrorSummary($e));
        }
    }

    if ($once) {
        $log('Done. updates=' . count($updates) . ' offset=' . $offset);
        break;
    }
}

function safeErrorSummary(Throwable $error): string
{
    if ($error instanceof TelegramApiException) {
        return $error->getMessage();
    }

    $message = $error->getMessage();

    return $message !== '' ? get_class($error) . ': ' . $message : get_class($error);
}

/**
 * Process a single update that the worker stored, instead of polling Telegram.
 */
function processUpdateFile(string $file, int $offset): void
{
    global $log;

    $raw = is_file($file) ? (string) file_get_contents($file) : '';

    $log('Bot started. mode=update-file offset=' . $offset);

    if (trim($raw) === '') {
        $log('update-file: missing or empty file ' . $file);

        return;
    }

    $update = json_decode($raw, true);

    if (!is_array($update)) {
        $log('update-file: invalid JSON in ' . $file);

        return;
    }

    try {
        if (isset($update['github_event']) && is_array($update['github_event'])) {
            handleGitHubEvent($update);
        } else {
            handleUpdate($update);
        }
    } catch (Throwable $e) {
        $log('update error: ' . safeErrorSummary($e));
        exit(1);
    }
}

function handleUpdate(array $update): void
{
    global $telegram, $service, $store, $chatId, $isAllowed, $log;

    $updateId = (int) ($update['update_id'] ?? 0);
    $kind = 'other';

    if (isset($update['callback_query'])) {
        $kind = 'callback';
    } elseif (isset($update['message']['text'])) {
        $kind = 'text';
    } elseif (isset($update['message'])) {
        $kind = 'message-no-text';
    }

    $log('update #' . $updateId . ' kind=' . $kind);

    // This bot serves exactly one group. Anything arriving from elsewhere is
    // dropped here, before it can reach Telegram or GitHub.
    $sourceChat = (string) ($update['message']['chat']['id'] ?? $update['callback_query']['message']['chat']['id'] ?? '');

    if ($sourceChat !== $chatId) {
        $log('ignored: update from chat ' . ($sourceChat === '' ? 'unknown' : $sourceChat));

        return;
    }

    if (isset($update['callback_query'])) {
        $callback = $update['callback_query'];
        $userId = (int) ($callback['from']['id'] ?? 0);

        if (!$isAllowed($userId)) {
            $log('callback from user ' . $userId . ' not allowed');

            return;
        }

        $data = (string) ($callback['data'] ?? '');
        $callbackId = (string) $callback['id'];
        $messageId = (int) ($callback['message']['message_id'] ?? 0);

        if ($data === 'ask') {
            answerCallback($callbackId, 'شمارهٔ PR را بفرست');
            $store->setAwaiting((string) $userId, 'auto');
            $log('menu: asked for a PR number');
            $telegram->sendMessage($chatId, Persian::rtl('شمارهٔ PR چند است؟ فقط عدد را بفرست.'));

            return;
        }

        if ($data === 'no') {
            answerCallback($callbackId, 'باشد');

            if ($messageId > 0) {
                $telegram->editMessageText($chatId, $messageId, Persian::rtl('باشد. کاری انجام نشد.'), ['inline_keyboard' => []]);
            }

            return;
        }

        if (preg_match('#^(upd|new):(\d{1,7})$#', $data, $m) === 1) {
            answerCallback($callbackId, 'در حال پردازش...');
            $log('menu choice: ' . $m[1] . ' pr=' . $m[2]);

            if ($messageId > 0) {
                $telegram->editMessageText($chatId, $messageId, Persian::rtl('شمارهٔ PR: ' . $m[2]), ['inline_keyboard' => []]);
            }

            runPlan((int) $m[2], $m[1] === 'upd');

            return;
        }

        if (preg_match('#^ghupd:(pr|issue|discussion):(\d{1,8})$#', $data, $m) === 1) {
            answerCallback($callbackId, 'در حال بررسی آپدیت...');
            if ($messageId > 0) {
                $notificationText = (string) ($callback['message']['text'] ?? '');
                if ($notificationText !== '') {
                    $telegram->editMessageText($chatId, $messageId, $notificationText, ['inline_keyboard' => []]);
                }
            }
            $segment = $m[1] === 'pr' ? 'pull' : $m[1] . 's';
            $target = GitHub::parseTargetUrl('https://github.com/joomla/joomla-cms/' . $segment . '/' . $m[2]);

            if ($target !== null) {
                runTarget($target, true, $messageId > 0 ? $messageId : null);
            }

            return;
        }

        if (!preg_match('#^(approve|cancel):([a-zA-Z0-9_-]+)$#', $data, $m)) {
            answerCallback($callbackId, 'دستور نامعتبر');

            return;
        }

        answerCallback($callbackId, 'در حال پردازش...');
        $log('callback action: ' . $m[1] . ' job=' . $m[2]);
        handleJobAction($m[1], $m[2]);

        return;
    }

    if (!isset($update['message']['text'])) {
        $log('no message text');

        return;
    }

    $message = $update['message'];
    $text = trim((string) $message['text']);
    $userId = (int) ($message['from']['id'] ?? 0);

    if (!$isAllowed($userId)) {
        $log('message from user ' . $userId . ' not allowed');

        return;
    }

    // People type these commands by hand: tolerate a missing leading slash and
    // stray trailing characters.
    $command = rtrim($text, "/ \t");

    $target = GitHub::parseTargetUrl($command);

    if ($target !== null && $target['type'] === 'pr') {
        $store->clearAwaiting((string) $userId);
        askAbout((int) $target['number'], $store->topicExists((int) $target['number']));

        return;
    }

    if ($target !== null) {
        $store->clearAwaiting((string) $userId);
        runTarget($target);

        return;
    }

    $awaiting = $store->getAwaiting((string) $userId);
    $pr = 0;
    $isUpdate = false;

    if ($awaiting !== null && preg_match('~^#?(\d{1,7})$~', $command, $n) === 1) {
        // We asked for a PR number and this is the answer.
        $store->clearAwaiting((string) $userId);
        $pr = (int) $n[1];
        $log('number received: pr=' . $pr . ' mode=' . $awaiting);
        askAbout($pr, $store->topicExists($pr));

        return;
    } elseif (preg_match('#^/?pr[-_]?(topic|update)(?:@\w+)?\s+(\d+)$#', $command, $m) === 1) {
        $store->clearAwaiting((string) $userId);
        $pr = (int) $m[2];
        $hasTopic = $store->topicExists($pr);
        $isUpdate = $m[1] === 'update';
        $log('explicit command: update=' . ($isUpdate ? 'yes' : 'no') . ' pr=' . $pr . ' topic=' . ($hasTopic ? 'yes' : 'no'));

        // An explicit command that contradicts the current state asks instead of acting.
        if (($isUpdate && !$hasTopic) || (!$isUpdate && $hasTopic)) {
            askAbout($pr, $hasTopic);

            return;
        }
    } elseif (preg_match('#^/?pr[-_]?(topic|update)(?:@\w+)?$#', $command, $m) === 1) {
        // No number given: ask for it instead of repeating a command list.
        $store->setAwaiting((string) $userId, $m[1]);
        $log('asked for a PR number, mode=' . $m[1]);
        $telegram->sendMessage($chatId, Persian::rtl('شمارهٔ PR چند است؟ فقط عدد را بفرست.'));

        return;
    } elseif ($awaiting !== null) {
        $log('awaited number was invalid');
        $telegram->sendMessage($chatId, Persian::rtl('عدد را نگرفتم. شمارهٔ PR را به رقم بفرست.'));

        return;
    } else {
        $log('no branch matched; showing the menu');

        if (str_starts_with($text, '/')) {
            $telegram->sendMessage($chatId, menuText(), null, menuKeyboard());
        }

        return;
    }

    runPlan($pr, $isUpdate);
}

/**
 * Ask whether to update the existing topic or create a missing one, with buttons.
 */
function askAbout(int $pr, bool $hasTopic): void
{
    global $telegram, $chatId, $log;

    $log('asking about pr=' . $pr . ' topic=' . ($hasTopic ? 'yes' : 'no'));

    $telegram->sendMessage(
        $chatId,
        Persian::rtl(
            'برای PR #' . $pr . ($hasTopic
                ? ' از قبل تاپیک ساخته شده است. آیا می‌خواهی آپدیتش کنم؟'
                : ' تاپیکی ساخته نشده است. بسازم؟')
        ),
        null,
        [
            'inline_keyboard' => [[
                [
                    'text'          => $hasTopic ? 'بله، آپدیت کن' : 'بله، بساز',
                    'callback_data' => ($hasTopic ? 'upd:' : 'new:') . $pr,
                ],
                ['text' => 'نه', 'callback_data' => 'no'],
            ]],
        ]
    );
}

/**
 * The entry point: what the user sees before anything else.
 */
function menuText(): string
{
    return Persian::rtl(
        'ربات ترجمهٔ PR، issue و discussion جوملا' . "\n\n"
        . 'لینک کامل مورد را بفرست تا نوع آن خودکار تشخیص داده و به فارسی ترجمه شود.' . "\n"
        . 'نمونه: https://github.com/joomla/joomla-cms/issues/123'
    );
}

/**
 * @return array<string, mixed>
 */
function menuKeyboard(): array
{
    return [
        'inline_keyboard' => [[
            ['text' => 'شمارهٔ PR را وارد می‌کنم', 'callback_data' => 'ask'],
        ]],
    ];
}

function runPlan(int $pr, bool $isUpdate): void
{
    global $telegram, $service, $store, $chatId, $log;

    $log('run plan: update=' . ($isUpdate ? 'yes' : 'no') . ' pr=' . $pr);

    $topic = $isUpdate ? $store->loadTopic($pr) : null;
    $threadId = $topic !== null ? (int) ($topic['thread_id'] ?? 0) : 0;
    $processThreadId = $threadId > 0 ? $threadId : null;
    $status = $telegram->sendMessage($chatId, Persian::rtl('در حال آماده‌سازی درخواست ادغام #' . $pr . ' ...'), $processThreadId);

    try {
        $job = $service->plan($pr, $isUpdate);
    } catch (Throwable $e) {
        $message = $e->getMessage();
        $log('plan error: ' . get_class($e) . ': ' . $message . ' @ ' . $e->getFile() . ':' . $e->getLine());

        if ($message === 'NO_TOPIC') {
            $telegram->editMessageText($chatId, $status['message_id'], Persian::rtl(
                'این درخواست ادغام هنوز تاپیکی ندارد؛ اول تاپیکش را بساز.'
            ));
        } else {
            $telegram->editMessageText($chatId, $status['message_id'], Persian::rtl('خطا: ' . $message));
        }

        return;
    }

    $jobId = bin2hex(random_bytes(6));
    if ($isUpdate) {
        $job['process_message_ids'] = [(int) ($status['message_id'] ?? 0)];
    }
    $store->savePending($jobId, $job);

    $summary = buildPreview($job);

    $keyboard = [
        'inline_keyboard' => [[
            ['text' => '✅ تأیید و ارسال', 'callback_data' => 'approve:' . $jobId],
            ['text' => 'لغو', 'callback_data' => 'cancel:' . $jobId],
        ]],
    ];

    $telegram->editMessageText($chatId, $status['message_id'], $summary);

    $confirmation = $telegram->sendMessage($chatId, Persian::rtl(
        'تأیید می‌کنی؟' . "\n"
        . ($job['is_update'] ? 'آپدیت درخواست ادغام #' . $pr : 'تاپیک درخواست ادغام #' . $pr)
    ), $processThreadId, $keyboard);
    if ($isUpdate) {
        $job['process_message_ids'][] = (int) ($confirmation['message_id'] ?? 0);
        $store->savePending($jobId, $job);
    }
}

function targetLabel(string $type): string
{
    return match ($type) {
        'pr' => 'درخواست ادغام',
        'discussion' => 'دیسکاشن',
        default => 'ایشو',
    };
}

/** @param array{type:string,number:int,url:string,key:string} $target */
function runTarget(array $target, bool $isUpdate = false, ?int $notificationMessageId = null): void
{
    global $telegram, $service, $store, $chatId, $log;

    $label = targetLabel($target['type']);
    $number = (int) $target['number'];
    $topic = $isUpdate
        ? ($target['type'] === 'pr' ? $store->loadTopic($number) : $store->loadTypedTopic($target['key']))
        : null;
    $threadId = (int) ($topic['thread_id'] ?? 0);
    $processThreadId = $threadId > 0 ? $threadId : null;
    $status = $telegram->sendMessage($chatId, Persian::rtl('در حال آماده‌سازی ' . $label . ' #' . $number . ' ...'), $processThreadId);

    try {
        $job = $target['type'] === 'pr'
            ? $service->plan((int) $target['number'], $isUpdate)
            : $service->planTarget($target, $isUpdate);
    } catch (Throwable $e) {
        $log('target plan error: ' . get_class($e) . ': ' . $e->getMessage());
        $telegram->editMessageText($chatId, $status['message_id'], Persian::rtl('خطا: ' . $e->getMessage()));

        return;
    }

    $jobId = bin2hex(random_bytes(6));
    if ($notificationMessageId !== null) {
        $job['notification_message_id'] = $notificationMessageId;
    }
    if ($isUpdate) {
        $job['process_message_ids'] = [(int) ($status['message_id'] ?? 0)];
    }
    $store->savePending($jobId, $job);
    $telegram->editMessageText($chatId, $status['message_id'], buildPreview($job));
    $confirmation = $telegram->sendMessage($chatId, Persian::rtl(
        'تأیید می‌کنی؟' . "\n" . $label . ' #' . $number
    ), $processThreadId, [
        'inline_keyboard' => [[
            ['text' => '✅ تأیید و ارسال', 'callback_data' => 'approve:' . $jobId],
            ['text' => 'لغو', 'callback_data' => 'cancel:' . $jobId],
        ]],
    ]);
    if ($isUpdate) {
        $job['process_message_ids'][] = (int) ($confirmation['message_id'] ?? 0);
        $store->savePending($jobId, $job);
    }
}

function answerCallback(string $callbackId, string $text): void
{
    global $telegram, $log;

    try {
        $telegram->answerCallbackQuery($callbackId, $text);
    } catch (Throwable $e) {
        // Telegram expires callback queries within seconds, and this bot polls
        // on a schedule. A failed acknowledgement must not abort the action.
        $log('callback ack failed: ' . safeErrorSummary($e));
    }
}

function handleJobAction(string $action, string $jobId): void
{
    global $telegram, $store, $chatId, $jobExecutor;

    $job = $store->loadPending($jobId);

    if ($job === null) {
        $telegram->sendMessage($chatId, Persian::rtl('این پیش‌نویس منقضی شده است.'));

        return;
    }

    if ($action === 'cancel') {
        $store->deletePending($jobId);
        $telegram->sendMessage($chatId, Persian::rtl('لغو شد.'), $job['thread_id'] ?? null);

        return;
    }

    executePendingJob($jobId, $job);
}

function executePendingJob(string $jobId, array $job): void
{
    global $telegram, $store, $chatId, $jobExecutor;

    $result = $jobExecutor->execute($jobId, $job);

    foreach ((array) ($job['process_message_ids'] ?? []) as $messageId) {
        if ((int) $messageId > 0) {
            removeUpdateNotification((int) $messageId);
        }
    }

    if (isset($job['notification_message_id']) && (int) $job['notification_message_id'] > 0) {
        removeUpdateNotification((int) $job['notification_message_id']);
    }

    clearGitHubNotification($job);

    // Keep update completion notices in the target topic; new translations stay in the main topic.
    $completionThreadId = !empty($job['is_update']) ? (int) ($job['thread_id'] ?? 0) : 0;
    $telegram->sendMessage($chatId, Persian::rtl($result['text']), $completionThreadId > 0 ? $completionThreadId : null);
    $store->deletePending($jobId);
}

function removeUpdateNotification(int $messageId): void
{
    global $telegram, $chatId, $log;

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        try {
            $telegram->deleteMessage($chatId, $messageId);

            return;
        } catch (Throwable $e) {
            $log('update notification delete failed attempt ' . $attempt . ': ' . safeErrorSummary($e));

            if ($attempt < 2) {
                sleep(1);
            }
        }
    }

    // If Telegram had a transient delete failure, at least remove the button
    // and mark the notification completed instead of leaving it actionable.
    try {
        $telegram->editMessageText($chatId, $messageId, Persian::rtl('✅ آپدیت با موفقیت ارسال شد.'), ['inline_keyboard' => []]);
    } catch (Throwable $e) {
        $log('update notification fallback failed: ' . safeErrorSummary($e));
    }
}

function clearGitHubNotification(array $job): void
{
    global $store;

    $number = (int) ($job['pr'] ?? 0);
    if ($number < 1) {
        return;
    }

    $type = (string) ($job['source_type'] ?? 'pr');
    if ($type === 'pr') {
        $topic = $store->loadTopic($number);
        if ($topic === null) {
            return;
        }

        unset($topic['notification_message_id']);
        $store->saveTopic($number, $topic);

        return;
    }

    $key = $type . '-' . $number;
    $topic = $store->loadTypedTopic($key);
    if ($topic === null) {
        return;
    }

    unset($topic['notification_message_id']);
    $store->saveTypedTopic($key, $topic);
}

/** Send one reusable notification per registered GitHub topic. */
function notifyGitHubUpdate(array $target, array &$topic): void
{
    global $telegram, $chatId;

    $label = $target['type'] === 'pr' ? 'PR' : ($target['type'] === 'issue' ? 'ایشو' : 'دیسکاشن');
    $text = Persian::rtl('🔔 ' . $label . ' #' . $target['number'] . " در GitHub به‌روزرسانی شد.");
    $keyboard = ['inline_keyboard' => [[[
        'text' => '🔄 آپدیت',
        'callback_data' => 'ghupd:' . $target['type'] . ':' . $target['number'],
    ]]]];
    $messageId = (int) ($topic['notification_message_id'] ?? 0);

    if ($messageId > 0) {
        try {
            $telegram->editMessageText((string) $chatId, $messageId, $text, $keyboard);

            return;
        } catch (TelegramApiException $e) {
            if ($e->reason !== 'message_not_found') {
                throw $e;
            }
        }
    }

    $sent = $telegram->sendMessage((string) $chatId, $text, (int) $topic['thread_id'], $keyboard);
    $newMessageId = (int) ($sent['message_id'] ?? 0);
    if ($newMessageId < 1) {
        throw new RuntimeException('GitHub update notification did not return a message id.');
    }

    $topic['notification_message_id'] = $newMessageId;
}

function updateKeyboard(string $type, int $number): array
{
    return ['inline_keyboard' => [[[
        'text' => '🔄 آپدیت',
        'callback_data' => 'ghupd:' . $type . ':' . $number,
    ]]]];
}

function syncTopicIcon(array &$topic, string $emoji): bool
{
    global $telegram, $chatId, $log;

    $threadId = (int) ($topic['thread_id'] ?? 0);

    if ($threadId < 1) {
        return false;
    }

    if (($topic['topic_icon'] ?? '') === $emoji) {
        return false;
    }

    try {
        $telegram->editForumTopicIconByEmoji($chatId, $threadId, $emoji);
        $topic['topic_icon'] = $emoji;
        return true;
    } catch (TelegramApiException $e) {
        if ($e->reason === 'topic_not_modified') {
            $topic['topic_icon'] = $emoji;
            return true;
        }

        $log('topic icon update failed for thread ' . $threadId . ': ' . $e->reason);
        return false;
    } catch (Throwable) {
        $log('topic icon update failed for thread ' . $threadId . ': runtime');
        return false;
    }
}

/** Process a verified GitHub webhook envelope fetched by the workflow. */
function handleGitHubEvent(array $envelope): void
{
    global $store, $telegram, $chatId, $log;

    $target = githubEventTarget((string) ($envelope['event'] ?? ''), $envelope['github_event']);

    if ($target === null) {
        return;
    }

    $topic = $target['type'] === 'pr'
        ? $store->loadTopic((int) $target['number'])
        : $store->loadTypedTopic($target['key']);

    if ($topic === null || (int) ($topic['thread_id'] ?? 0) < 1) {
        return;
    }

    $delivery = (string) ($envelope['delivery'] ?? '');
    if ($delivery !== '' && (string) ($topic['last_github_delivery'] ?? '') === $delivery) {
        return;
    }

    $eventAt = githubEventTimestamp((string) ($envelope['event'] ?? ''), $envelope['github_event']);
    if ($eventAt !== '' && $eventAt <= (string) ($topic['last_github_seen_at'] ?? '')) {
        $log('github update skipped (stale event): ' . $target['type'] . '-' . $target['number']);
        return;
    }

    if ($eventAt !== '') {
        $topic['last_github_seen_at'] = $eventAt;
    }

    try {
        notifyGitHubUpdate($target, $topic);
    } catch (Throwable $e) {
        $log('github notification failed for ' . $target['type'] . '-' . $target['number'] . ': ' . safeErrorSummary($e));
    }

    if (($envelope['event'] ?? '') === 'pull_request') {
        $pull = $envelope['github_event']['pull_request'] ?? null;

        if (is_array($pull)) {
            syncTopicIcon($topic, TopicIcon::emoji($pull));
        }
    }

    if ($delivery !== '') {
        if ($target['type'] === 'pr') {
            $topic['last_github_delivery'] = $delivery;
            $store->saveTopic((int) $target['number'], $topic);
        } else {
            $store->updateTypedTopic($target['key'], static function (array $topic) use ($delivery): array {
                $topic['last_github_delivery'] = $delivery;

                return $topic;
            });
        }
    }

    $log('github update notified: ' . $target['type'] . '-' . $target['number']);
}

function githubEventTimestamp(string $event, array $payload): string
{
    $item = match ($event) {
        'issue_comment', 'discussion_comment', 'pull_request_review_comment' => $payload['comment'] ?? null,
        'pull_request' => $payload['pull_request'] ?? null,
        'issues' => $payload['issue'] ?? null,
        'discussion' => $payload['discussion'] ?? null,
        default => null,
    };

    if (!is_array($item)) {
        return '';
    }

    return (string) ($item['updated_at'] ?? $item['updatedAt'] ?? $item['created_at'] ?? $item['createdAt'] ?? '');
}

/**
 * Webhook-independent safety net for repositories where source webhooks cannot
 * be installed. It only notifies already registered topics; it never creates a
 * translation job or translates GitHub content.
 */
function pollGitHubTopics(): void
{
    global $store, $github, $telegram, $chatId, $log;

    foreach ($store->allTopics() as $entry) {
        $type = $entry['type'];
        $number = $entry['number'];
        $topic = $entry['topic'];
        $after = (string) ($topic['last_github_seen_at'] ?? '');

        // Fetch the current state of the PR/issue/discussion.
        $currentState = '';
        $pull = null;
        $discussion = null;
        try {
            if ($type === 'pr') {
                $pull = $github->pull($number);
                if (($pull['merged'] ?? false) === true) {
                    $currentState = 'merged';
                } elseif (($pull['state'] ?? '') === 'closed') {
                    $currentState = 'closed';
                } else {
                    $currentState = 'open';
                }
            } elseif ($type === 'issue') {
                $issue = $github->issue($number);
                $currentState = (string) ($issue['state'] ?? '');
            } elseif ($type === 'discussion') {
                $discussion = $github->discussion($number);
                $currentState = ($discussion['closed'] ?? false) ? 'closed' : 'open';
            }
        } catch (Throwable $e) {
            $log('github poll state fetch failed for ' . $type . '-' . $number . ': ' . safeErrorSummary($e));
        }

        // Check if state changed.
        $stateChanged = false;
        $oldState = (string) ($topic['github_state'] ?? '');
        if ($currentState !== '' && $oldState !== '' && $currentState !== $oldState) {
            $stateChanged = true;
        }
        if ($currentState !== '' && $oldState === '') {
            // First time: just store the state, don't notify.
            $topic['github_state'] = $currentState;
        }

        try {
            if ($type === 'discussion' && $discussion !== null) {
                $items = (array) ($discussion['comments']['nodes'] ?? []);
            } elseif ($type === 'discussion') {
                $disc = $github->discussion($number);
                $items = (array) ($disc['comments']['nodes'] ?? []);
            } else {
                $items = $github->issueComments($number);
            }
        } catch (Throwable $e) {
            $log('github poll failed for ' . $type . '-' . $number . ': ' . safeErrorSummary($e));
            continue;
        }

        if ($after === '') {
            // First poll for this topic: use the latest comment's updated_at
            // as baseline instead of last_comment_at/last_item_at (which
            // are created_at values and may be earlier than updated_at).
            $latestUpdated = '';
            foreach ($items as $item) {
                $u = (string) ($item['updated_at'] ?? $item['updatedAt'] ?? '');
                if ($u !== '' && $u > $latestUpdated) {
                    $latestUpdated = $u;
                }
            }
            if ($latestUpdated !== '') {
                $after = $latestUpdated;
                $topic['last_github_seen_at'] = $after;
                if ($type === 'pr') {
                    $store->saveTopic($number, $topic);
                } else {
                    $store->saveTypedTopic($type . '-' . $number, $topic);
                }
                $log('github poll: initialized last_github_seen_at for ' . $type . '-' . $number);
            } else {
                $after = (string) ($type === 'pr'
                    ? ($topic['last_comment_at'] ?? $topic['last_item_at'] ?? '')
                    : ($topic['last_item_at'] ?? ''));
            }
        }

        $newest = $after;
        $count = 0;

        foreach ($items as $item) {
            // updated_at also catches an edited GitHub comment.
            $created = (string) ($item['updated_at'] ?? $item['updatedAt'] ?? $item['created_at'] ?? $item['createdAt'] ?? '');

            if ($created === '' || ($after !== '' && $created <= $after)) {
                continue;
            }

            $count++;
            if ($created > $newest) {
                $newest = $created;
            }
        }

        // Sync topic icon based on PR state (merged/closed/RTC label).
        $iconChanged = false;
        if ($type === 'pr') {
            try {
                if ($pull === null) {
                    $pull = $github->pull($number);
                }
                $computedEmoji = TopicIcon::emoji($pull);
                $log('topic icon check for ' . $type . '-' . $number . ': current=' . ($topic['topic_icon'] ?? '?') . ' computed=' . $computedEmoji . ' labels=' . implode(',', array_map(fn($l) => $l['name'] ?? '?', is_array($pull['labels'] ?? null) ? $pull['labels'] : [])) . ' state=' . ($pull['state'] ?? '?') . ' merged=' . var_export($pull['merged'] ?? null, true));
                $iconChanged = syncTopicIcon($topic, $computedEmoji);
            } catch (Throwable $e) {
                $log('topic icon poll failed for ' . $type . '-' . $number . ': ' . safeErrorSummary($e));
            }
        }

        // Update github_state if changed.
        if ($currentState !== '' && $oldState !== '' && $currentState !== $oldState) {
            $topic['github_state'] = $currentState;
        } elseif ($currentState !== '' && $oldState === '') {
            $topic['github_state'] = $currentState;
        }

        if ($count === 0 || $newest === $after) {
            // If icon changed or state changed, send a notification.
            if ($iconChanged || $stateChanged) {
                try {
                    notifyGitHubUpdate([
                        'type' => $type,
                        'number' => $number,
                    ], $topic);
                } catch (Throwable $e) {
                    $log('github notification failed for ' . $type . '-' . $number . ': ' . safeErrorSummary($e));
                }
                if ($iconChanged) {
                    $topic['last_github_seen_at'] = $newest;
                }
            }

            if ($type === 'pr') {
                $store->saveTopic($number, $topic);
            } else {
                $store->saveTypedTopic($type . '-' . $number, $topic);
            }
            continue;
        }

        // The poll is a safety net for missed webhooks: it detects real
        // updates (comments with updated_at > last_github_seen_at) and
        // notifies. It only notifies when there is a genuine new/edited
        // comment, not for minor timestamp discrepancies.
        try {
            notifyGitHubUpdate([
                'type' => $type,
                'number' => $number,
            ], $topic);
        } catch (Throwable $e) {
            $log('github notification failed for ' . $type . '-' . $number . ': ' . safeErrorSummary($e));
            continue;
        }

        $topic['last_github_seen_at'] = $newest;

        if ($type === 'pr') {
            $store->saveTopic($number, $topic);
        } else {
            $store->saveTypedTopic($type . '-' . $number, $topic);
        }

        $log('github poll notified: ' . $type . '-' . $number . ' changes=' . $count);
    }
}

/** @return array{type:string,number:int,url:string,key:string}|null */
function githubEventTarget(string $event, array $payload): ?array
{
    $item = match ($event) {
        'pull_request', 'pull_request_review', 'pull_request_review_comment' => $payload['pull_request'] ?? null,
        'issues', 'issue_comment' => $payload['issue'] ?? null,
        'discussion', 'discussion_comment' => $payload['discussion'] ?? null,
        default => null,
    };

    if (!is_array($item)) {
        return null;
    }

    if (($event === 'issues' || $event === 'issue_comment') && isset($item['pull_request'])) {
        $item['html_url'] = 'https://github.com/joomla/joomla-cms/pull/' . (int) ($item['number'] ?? 0);
    }

    $url = (string) ($item['html_url'] ?? '');

    return $url === '' ? null : GitHub::parseTargetUrl($url);
}

function buildPreview(array $job): string
{
    $counts = PrJobExecutor::previewCounts($job['actions']);
    $count = $counts['messages'];
    $photos = $counts['photos'];
    $type = (string) ($job['source_type'] ?? 'pr');
    $label = $type === 'discussion' ? 'دیسکاشن' : ($type === 'issue' ? 'ایشو' : 'PR');

    $lines = [
        'پیش‌نمایش ' . $label . ' #' . $job['pr'] . ($job['is_update'] ? ' (آپدیت)' : ' (تاپیک جدید)'),
        '',
        'عنوان تاپیک: ' . $job['topic_name'],
        'تعداد پیام: ' . $count,
        'تعداد عکس: ' . $photos,
    ];

    if (!empty($job['warnings'])) {
        $lines[] = '';
        $lines[] = implode(' | ', $job['warnings']);
    }

    return Persian::rtl(implode("\n", $lines));
}
