<?php

declare(strict_types=1);

final class Telegram implements TelegramSender
{
    private TelegramRateLimit $rateLimit;
    private array $topicIconIds = [];

    public function __construct(private string $token, ?TelegramRateLimit $rateLimit = null)
    {
        $this->rateLimit = $rateLimit ?? new TelegramRateLimit();
    }

    private function url(string $method): string
    {
        return 'https://api.telegram.org/bot' . $this->token . '/' . $method;
    }

    /**
     * The type of "result" depends on the method: most return an object, but
     * some (answerCallbackQuery, deleteMessage) return a bare true.
     *
     * @param array<string, mixed> $params
     */
    public function call(string $method, array $params = [], int $timeout = 60, int $networkRetries = 0): mixed
    {
        $res = Http::form($this->url($method), $params, $timeout, $networkRetries);

        if (!is_array($res['json']) || ($res['json']['ok'] ?? false) !== true) {
            throw $this->apiFailure($method, $res);
        }

        return $res['json']['result'];
    }

    /** @param array<string, mixed> $response */
    private function apiFailure(string $method, array $response): TelegramApiException
    {
        $json = is_array($response['json'] ?? null) ? $response['json'] : [];
        $parameters = is_array($json['parameters'] ?? null) ? $json['parameters'] : [];
        $description = (string) ($json['description'] ?? '');

        return new TelegramApiException(
            $method,
            is_int($json['error_code'] ?? null) ? $json['error_code'] : null,
            is_int($parameters['retry_after'] ?? null) ? $parameters['retry_after'] : null,
            preg_match('/parse|entity/i', $description) === 1,
            self::failureReason($description)
        );
    }

    private static function failureReason(string $description): string
    {
        $description = strtolower($description);

        return match (true) {
            str_contains($description, 'message thread not found'),
            str_contains($description, 'thread not found') => 'thread_not_found',
            str_contains($description, 'topic_not_modified'),
            str_contains($description, 'not modified') => 'topic_not_modified',
            str_contains($description, 'topic is closed'),
            str_contains($description, 'topic_closed') => 'topic_closed',
            str_contains($description, 'not enough rights'),
            str_contains($description, 'administrator rights') => 'not_enough_rights',
            str_contains($description, 'message to edit not found'),
            str_contains($description, 'message not found') => 'message_not_found',
            str_contains($description, 'custom emoji'),
            str_contains($description, 'icon_custom_emoji_id') => 'invalid_topic_icon',
            str_contains($description, 'bad request') => 'bad_request',
            default => 'unknown',
        };
    }

    /**
     * Sends text that is parsed as HTML. When Telegram rejects an entity the
     * text is escaped and retried, because an unstyled message beats no message.
     *
     * @param array<string, mixed> $params
     */
    private function callText(string $method, array $params, int $timeout = 60, int $networkRetries = 0): mixed
    {
        try {
            return $this->call($method, $params, $timeout, $networkRetries);
        } catch (TelegramApiException $e) {
            if (!$e->parseError) {
                throw $e;
            }

            foreach (['text', 'caption'] as $field) {
                if (isset($params[$field])) {
                    $params[$field] = htmlspecialchars((string) $params[$field], ENT_QUOTES | ENT_SUBSTITUTE);
                }
            }

            if (isset($params['rich_message'])) {
                $rich = json_decode((string) $params['rich_message'], true);

                if (is_array($rich)) {
                    foreach (['html', 'markdown'] as $key) {
                        if (isset($rich[$key])) {
                            $rich[$key] = htmlspecialchars((string) $rich[$key], ENT_QUOTES | ENT_SUBSTITUTE);
                        }
                    }

                    $params['rich_message'] = self::encode($rich);
                }
            }

            return $this->call($method, $params, $timeout, $networkRetries);
        }
    }

    /**
     * @param array<string, mixed> $value
     */
    private static function encode(array $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Rich messages are the only way to get a Persian message laid out from the
     * right. Two details matter: Telegram does not turn a newline into a line
     * break, and the bubble only starts from the right when the message ends
     * with a real <br> tag. The RLM marks are kept: without them a two-line
     * Persian message stays left-aligned on the desktop client.
     */
    private static function richMessage(string $text): string
    {
        return TelegramMessageFormatter::richMessage($text);
    }

    /**
     * Long polling. Blocks up to $timeout seconds.
     */
    public function getUpdates(int $offset, int $timeout = 50): array
    {
        $res = Http::form($this->url('getUpdates'), [
            'offset'          => $offset,
            'timeout'         => $timeout,
            'allowed_updates' => json_encode(['message', 'callback_query']),
        ], $timeout + 20);

        if (!is_array($res['json']) || ($res['json']['ok'] ?? false) !== true) {
            throw $this->apiFailure('getUpdates', $res);
        }

        return $res['json']['result'];
    }

    public function sendMessage(string $chatId, string $text, ?int $threadId = null, ?array $keyboard = null): array
    {
        $params = [
            'chat_id'      => $chatId,
            'rich_message' => self::richMessage($text),
        ];

        if ($threadId !== null) {
            $params['message_thread_id'] = $threadId;
        }

        if ($keyboard !== null) {
            $params['reply_markup'] = json_encode($keyboard);
        }

        return $this->rateLimit->call(fn () => $this->callText('sendRichMessage', $params));
    }

    public function sendPhoto(string $chatId, string $photoUrl, ?string $caption = null, ?int $threadId = null): array
    {
        $params = [
            'chat_id' => $chatId,
            'photo'   => $photoUrl,
        ];

        if ($caption !== null && $caption !== '') {
            $params['caption'] = TelegramMessageFormatter::prefixLrm($caption);
            $params['parse_mode'] = 'HTML';
        }

        if ($threadId !== null) {
            $params['message_thread_id'] = $threadId;
        }

        return $this->rateLimit->call(fn () => $this->callText('sendPhoto', $params, 120));
    }

    public function editMessageText(string $chatId, int $messageId, string $text, ?array $keyboard = null): array|bool
    {
        $params = [
            'chat_id'      => $chatId,
            'message_id'   => $messageId,
            'rich_message' => self::richMessage($text),
        ];

        if ($keyboard !== null) {
            $params['reply_markup'] = json_encode($keyboard);
        }

        return $this->rateLimit->call(fn () => $this->callText('editMessageText', $params, 60, 2));
    }

    public function editMessageCaption(string $chatId, int $messageId, string $caption): array|bool
    {
        return $this->callText('editMessageCaption', [
            'chat_id'    => $chatId,
            'message_id' => $messageId,
            'caption'    => TelegramMessageFormatter::prefixLrm($caption),
            'parse_mode' => 'HTML',
        ]);
    }

    public function deleteMessage(string $chatId, int $messageId): bool
    {
        return (bool) $this->call('deleteMessage', [
            'chat_id'    => $chatId,
            'message_id' => $messageId,
        ]);
    }

    public function createForumTopic(string $chatId, string $name): array
    {
        $iconId = $this->laboratoryIconId();

        return $this->rateLimit->call(fn () => $this->call('createForumTopic', [
            'chat_id'              => $chatId,
            'name'                 => $name,
            'icon_custom_emoji_id' => $iconId,
        ]));
    }

    /** @return array<int, array<string, mixed>> */
    public function getForumTopicIconStickers(): array
    {
        $result = $this->rateLimit->call(fn () => $this->call('getForumTopicIconStickers'));

        return is_array($result) ? $result : [];
    }

    public function laboratoryIconId(): string
    {
        return $this->iconIdByEmoji('🧪', 'Telegram laboratory test tube topic icon was not found.');
    }

    public function iconIdByEmoji(string $emoji, string $notFound): string
    {
        if (isset($this->topicIconIds[$emoji])) {
            return $this->topicIconIds[$emoji];
        }

        foreach ($this->getForumTopicIconStickers() as $sticker) {
            if (($sticker['emoji'] ?? '') === $emoji && (string) ($sticker['custom_emoji_id'] ?? '') !== '') {
                return $this->topicIconIds[$emoji] = (string) $sticker['custom_emoji_id'];
            }
        }

        throw new RuntimeException($notFound);
    }

    public function editForumTopicIconByEmoji(string $chatId, int $threadId, string $emoji): bool
    {
        return $this->editForumTopicIcon(
            $chatId,
            $threadId,
            $this->iconIdByEmoji($emoji, 'Telegram topic icon "' . $emoji . '" was not found.')
        );
    }

    public function editForumTopicIcon(string $chatId, int $threadId, string $iconId): bool
    {
        try {
            return (bool) $this->rateLimit->call(fn () => $this->call('editForumTopic', [
                'chat_id'              => $chatId,
                'message_thread_id'    => $threadId,
                'icon_custom_emoji_id' => $iconId,
            ]));
        } catch (TelegramApiException $e) {
            // No change means the topic already has the requested icon.
            if ($e->reason === 'topic_not_modified') {
                return true;
            }

            throw $e;
        }
    }

    public function editForumTopic(string $chatId, int $threadId, string $name): bool
    {
        return (bool) $this->call('editForumTopic', [
            'chat_id'           => $chatId,
            'message_thread_id' => $threadId,
            'name'              => $name,
        ]);
    }

    public function answerCallbackQuery(string $callbackId, ?string $text = null): bool
    {
        $params = ['callback_query_id' => $callbackId];

        if ($text !== null && $text !== '') {
            $params['text'] = TelegramMessageFormatter::prefixLrm($text);
        }

        return (bool) $this->call('answerCallbackQuery', $params);
    }
}
