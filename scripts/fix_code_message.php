<?php

declare(strict_types=1);

/**
 * Send or edit the one-off code message from fix-code-message.request.json.
 *
 * The Bot API has no getMessage, so the exact text comes from the repository.
 * The script tries to edit the target message first and falls back to a reply
 * when the bot cannot edit it. It marks the request processed on success.
 */

require __DIR__ . '/../src/Http.php';
require __DIR__ . '/../src/Persian.php';

final class CodeMessageFix
{
    private const API = 'https://api.telegram.org/bot';

    public static function run(string $requestPath): int
    {
        if (!is_file($requestPath)) {
            return 0;
        }

        $request = json_decode((string) file_get_contents($requestPath), true);

        if (!is_array($request) || ($request['processed'] ?? false) === true) {
            return 0;
        }

        $textFile = __DIR__ . '/../' . ($request['text_file'] ?? 'data/code_message.txt');

        if (!is_file($textFile)) {
            fwrite(STDERR, "code message: missing text file {$textFile}\n");

            return 1;
        }

        $token = (string) getenv('PR_BOT_TOKEN');

        if ($token === '') {
            fwrite(STDERR, "code message: PR_BOT_TOKEN is missing\n");

            return 1;
        }

        $html = self::toHtml((string) file_get_contents($textFile));
        $html = Persian::rtl($html);
        $messageId = (int) ($request['message_id'] ?? 0);
        $replyTo = (int) ($request['reply_to_message_id'] ?? 0);
        $lastError = '';
        $chats = array_values(array_unique(array_filter([
            (string) getenv('PR_CHAT_ID'),
            (string) ($request['chat'] ?? ''),
        ])));

        try {
            foreach ($chats as $chatId) {
                if ($chatId === '') {
                    continue;
                }

                $edit = self::api($token, 'editMessageText', [
                    'chat_id'      => $chatId,
                    'message_id'   => $messageId,
                    'text'         => $html,
                    'parse_mode'   => 'HTML',
                ]);

                if (self::ok($edit)) {
                    self::markProcessed($requestPath, $request);
                    fwrite(STDOUT, "code message: edited {$messageId} in {$chatId}\n");

                    return 0;
                }

                $lastError = self::description($edit);

                if ($replyTo > 0) {
                    $send = self::api($token, 'sendMessage', [
                        'chat_id'              => $chatId,
                        'text'                 => $html,
                        'parse_mode'           => 'HTML',
                        'reply_to_message_id'  => $replyTo,
                    ]);

                    if (self::ok($send)) {
                        self::markProcessed($requestPath, $request);
                        fwrite(STDOUT, "code message: sent reply to {$replyTo} in {$chatId}\n");

                        return 0;
                    }

                    $lastError = self::description($send);
                }
            }
        } catch (Throwable) {
            fwrite(STDERR, "code message: Telegram request failed\n");

            return 1;
        }

        fwrite(STDERR, 'code message: edit and reply were both rejected');
        if ($lastError !== '') {
            fwrite(STDERR, ": {$lastError}");
        }
        fwrite(STDERR, "\n");

        return 1;
    }

    private static function toHtml(string $text): string
    {
        $html = preg_replace_callback(
            '#```php\s*(.*?)\s*```#is',
            static fn (array $m): string => '<pre><code class="language-php">'
                . htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</code></pre>',
            $text
        );

        if ($html === null) {
            throw new RuntimeException('code message: could not convert the text to HTML.');
        }

        return $html;
    }

    private static function api(string $token, string $method, array $params): array
    {
        return Http::form(self::API . $token . '/' . $method, $params);
    }

    private static function ok(array $response): bool
    {
        $json = $response['json'] ?? null;

        return is_array($json) && ($json['ok'] ?? false) === true;
    }

    private static function description(array $response): string
    {
        $json = is_array($response['json'] ?? null) ? $response['json'] : [];

        return (string) ($json['description'] ?? '');
    }

    private static function markProcessed(string $requestPath, array $request): void
    {
        $request['processed'] = true;
        file_put_contents(
            $requestPath,
            json_encode($request, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }
}

exit(CodeMessageFix::run(__DIR__ . '/../fix-code-message.request.json'));