<?php

declare(strict_types=1);

require __DIR__ . '/LabelColorIcon.php';
require __DIR__ . '/TopicIcon.php';

final class PrService
{
    private array $nameCache = [];
    private string $nameCachePath;

    public function __construct(
        private GitHub $github,
        private Translator $translator,
        private Store $store,
        private array $labels,
        private string $stateDir
    ) {
        $this->nameCachePath = $stateDir . '/usernames.json';

        if (is_file($this->nameCachePath)) {
            $decoded = json_decode((string) file_get_contents($this->nameCachePath), true);
            $this->nameCache = is_array($decoded) ? $decoded : [];
        }
    }

    /**
     * Build the full action plan for a PR.
     *
     * @return array{pr:int, is_update:bool, topic_name:string, thread_id:?int, actions:array, last_item_at:?string, warnings:array}
     */
    public function plan(int $pr, bool $isUpdate): array
    {
        $pull = $this->github->pull($pr);

        if (!isset($pull['title'], $pull['user']['login'])) {
            throw new RuntimeException('PR #' . $pr . ' not found or API response is incomplete.');
        }

        $threadId = null;
        $lastCommentAt = null;

        if ($isUpdate) {
            $topic = $this->store->loadTopic($pr);

            if ($topic === null) {
                throw new RuntimeException('NO_TOPIC');
            }

            $threadId = (int) ($topic['thread_id'] ?? 0);
            $lastCommentAt = (string) ($topic['last_comment_at'] ?? '');
        }

        $topicName = $this->topicName($pr, (string) $pull['title']);
        $actions = [];
        $warnings = [];
        $newest = null;

        if (!$isUpdate) {
            $actions[] = ['kind' => 'topic', 'name' => $topicName];
            $actions[] = ['kind' => 'topic_icon', 'emoji' => TopicIcon::emoji($pull)];
            $actions[] = ['kind' => 'message', 'text' => $this->header(
                (string) $pull['user']['login'],
                (string) ($pull['author_association'] ?? 'NONE'),
                (string) ($pull['created_at'] ?? '')
            )];

            $title = $this->translator->translateTitle((string) $pull['title']);
            $link = $this->initialLinks($pr);
            $actions = array_merge($actions, $this->bodyActions(
                (string) ($pull['body'] ?? ''),
                $title . "\n\n" . $link . "\n\n"
            ));
            $newest = (string) ($pull['created_at'] ?? '');
        }

        $items = $this->conversationItems($pr, $lastCommentAt);

        foreach ($items as $item) {
            $createdAt = (string) $item['created_at'];

            if ($newest === null || $createdAt > $newest) {
                $newest = $createdAt;
            }

            foreach ($this->itemActions($item) as $action) {
                $actions[] = $action;
            }
        }

        if ($isUpdate && count($actions) === 0) {
            $warnings[] = 'No new items.';
        }

        return [
            'pr'           => $pr,
            'is_update'    => $isUpdate,
            'topic_name'   => $topicName,
            'thread_id'    => $threadId,
            'actions'      => $actions,
            'last_item_at' => $newest,
            'warnings'     => $warnings,
        ];
    }

    /** @param array{type:string,number:int,url:string,key:string} $target */
    public function planTarget(array $target, bool $isUpdate = false): array
    {
        $type = $target['type'];
        $number = (int) $target['number'];
        $item = $type === 'issue' ? $this->github->issue($number) : $this->github->discussion($number);

        if ($type === 'issue' && isset($item['pull_request'])) {
            throw new RuntimeException('The supplied issue URL is a pull request URL.');
        }

        $author = $type === 'discussion'
            ? (string) ($item['author']['login'] ?? '')
            : (string) ($item['user']['login'] ?? '');
        $createdAt = $type === 'discussion'
            ? (string) ($item['createdAt'] ?? '')
            : (string) ($item['created_at'] ?? '');
        $title = (string) ($item['title'] ?? '');

        if ($title === '' || $author === '') {
            throw new RuntimeException(ucfirst($type) . ' #' . $number . ' response is incomplete.');
        }

        $topicName = $this->targetTopicName($type, $number, $title);
        $topicKey = (string) $target['key'];
        $existingTopic = $isUpdate ? $this->store->loadTypedTopic($topicKey) : null;

        if ($isUpdate && $existingTopic === null) {
            throw new RuntimeException('NO_TOPIC');
        }

        $association = $type === 'discussion'
            ? (string) ($item['authorAssociation'] ?? 'NONE')
            : (string) ($item['author_association'] ?? 'NONE');
        $actions = [];

        if (!$isUpdate) {
            $actions = [
                ['kind' => 'topic', 'name' => $topicName],
                ['kind' => 'message', 'text' => $this->header($author, $association, $createdAt)],
            ];
            $actions = array_merge($actions, $this->bodyActions(
                (string) ($item['body'] ?? ''),
                $this->translator->translateTitle($title) . "\n\n"
                . '<a href="' . $target['url'] . '">' . $target['url'] . '</a>' . "\n\n"
            ));
        }

        $comments = $type === 'discussion'
            ? (array) (($item['comments']['nodes'] ?? []))
            : $this->github->issueComments($number);

        $after = (string) ($existingTopic['last_item_at'] ?? '');
        $lastItemAt = $isUpdate ? $after : $createdAt;

        foreach ($comments as $comment) {
            $commentAt = $type === 'discussion'
                ? (string) ($comment['createdAt'] ?? '')
                : (string) ($comment['created_at'] ?? '');

            if ($isUpdate && ($after === '' || $commentAt <= $after)) {
                continue;
            }

            if ($commentAt > $lastItemAt) {
                $lastItemAt = $commentAt;
            }

            $commentAuthor = $type === 'discussion'
                ? (string) ($comment['author']['login'] ?? '')
                : (string) ($comment['user']['login'] ?? '');
            $commentBody = (string) ($comment['body'] ?? '');

            if ($commentAuthor === '' || $commentBody === '') {
                continue;
            }

            $actions = array_merge($actions, $this->itemActions([
                'type'               => 'comment',
                'created_at'         => $type === 'discussion' ? (string) ($comment['createdAt'] ?? '') : (string) ($comment['created_at'] ?? ''),
                'login'              => $commentAuthor,
                'author_association' => $type === 'discussion' ? (string) ($comment['authorAssociation'] ?? 'NONE') : (string) ($comment['author_association'] ?? 'NONE'),
                'body'               => $commentBody,
            ]));
        }

        return [
            'pr'           => $number,
            'source_type'  => $type,
            'source_url'   => $target['url'],
            'topic_key'    => $target['key'],
            'is_update'    => $isUpdate,
            'topic_name'   => $topicName,
            'thread_id'    => $isUpdate ? (int) ($existingTopic['thread_id'] ?? 0) : null,
            'actions'      => $actions,
            'last_item_at' => $lastItemAt,
            'warnings'     => [],
        ];
    }

    private function initialLinks(int $pr): string
    {
        $trackerUrl = 'https://issues.joomla.org/tracker/joomla-cms/' . $pr;
        $githubUrl = 'https://github.com/joomla/joomla-cms/pull/' . $pr;

        return '<a href="' . $trackerUrl . '">' . $trackerUrl . '</a>' . "\n"
            . '<a href="' . $githubUrl . '">' . $githubUrl . '</a>';
    }

    private function targetTopicName(string $type, int $number, string $rawTitle): string
    {
        $translated = $this->translator->translateTitle($rawTitle);
        $label = $type === 'discussion' ? 'بحث' : 'ایشو';

        return '[' . $label . ' #' . $number . '] - ' . trim($translated);
    }

    private function conversationItems(int $pr, ?string $after): array
    {
        $items = [];

        foreach ($this->github->issueComments($pr) as $c) {
            $items[] = [
                'type'               => 'comment',
                'created_at'         => (string) ($c['created_at'] ?? ''),
                'login'              => (string) ($c['user']['login'] ?? ''),
                'author_association' => (string) ($c['author_association'] ?? 'NONE'),
                'body'               => (string) ($c['body'] ?? ''),
            ];
        }

        foreach ($this->github->reviews($pr) as $r) {
            $state = (string) ($r['state'] ?? '');

            if ($state === '' || $state === 'COMMENTED') {
                continue;
            }

            $items[] = [
                'type'               => 'review',
                'created_at'         => (string) ($r['submitted_at'] ?? $r['created_at'] ?? ''),
                'login'              => (string) ($r['user']['login'] ?? ''),
                'author_association' => (string) ($r['author_association'] ?? 'NONE'),
                'state'              => $state,
                'body'               => (string) ($r['body'] ?? ''),
            ];
        }

        foreach ($this->github->timeline($pr) as $e) {
            $event = (string) ($e['event'] ?? '');

            $allowed = ['labeled', 'unlabeled', 'renamed', 'cross-referenced', 'review_requested', 'review_requested_removed', 'closed', 'merged', 'reopened'];

            if (!in_array($event, $allowed, true)) {
                continue;
            }

            $items[] = [
                'type'       => 'event',
                'event'      => $event,
                'created_at' => (string) ($e['created_at'] ?? ''),
                'login'      => (string) ($e['actor']['login'] ?? ($e['user']['login'] ?? '')),
                'raw'        => $e,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp($a['created_at'], $b['created_at']);
        });

        if ($after !== null && $after !== '') {
            $items = array_values(array_filter($items, static function (array $item) use ($after): bool {
                return $item['created_at'] > $after;
            }));
        }

        return $items;
    }

    private function itemActions(array $item): array
    {
        $actions = [];

        if ($item['type'] === 'event') {
            $actions[] = ['kind' => 'message', 'text' => $this->eventMessage($item)];

            return $actions;
        }

        $actions[] = ['kind' => 'message', 'text' => $this->header(
            $item['login'],
            $item['author_association'],
            $item['created_at']
        )];

        $prefix = '';

        if ($item['type'] === 'review') {
            $state = $this->labels['review_state'][$item['state']] ?? $item['state'];
            $prefix = Persian::rtl($state) . "\n\n";
        }

        return array_merge($actions, $this->bodyActions($item['body'], $prefix));
    }

    private function bodyActions(string $body, string $prefix = ''): array
    {
        $actions = [];
        $buffer = '';
        $quoteDepth = 0;
        $pendingPhotos = [];
        $prefixPending = $prefix !== '';
        $translator = $this->translator;

        $flush = function () use (&$actions, &$buffer, &$pendingPhotos, &$prefixPending, $prefix, $translator): string {
            $translated = $translator->translateBody($buffer);
            $text = trim($translated);

            if ($text !== '') {
                if ($prefixPending) {
                    $text = trim($prefix . "\n\n" . $text);
                    $prefixPending = false;
                }

                $actions[] = ['kind' => 'message', 'text' => Persian::rtl($text)];
            }

            $lines = $text === '' ? [] : array_filter(array_map('trim', explode("\n", $text)));
            $lastLine = (string) (end($lines) ?: '');

            foreach ($pendingPhotos as $photo) {
                $caption = $photo['alt'] !== '' ? $translator->translateTitle($photo['alt']) : $lastLine;
                $actions[] = [
                    'kind' => 'photo',
                    'url' => $photo['url'],
                    'caption' => $caption === '' ? null : Persian::rtl($caption),
                ];
            }

            $buffer = '';
            $pendingPhotos = [];

            return $lastLine;
        };

        foreach ($this->segments($body) as $segment) {
            if ($segment['type'] === 'text') {
                $buffer .= $segment['html'];

                $lower = strtolower($segment['html']);
                $quoteDepth += substr_count($lower, '<blockquote') - substr_count($lower, '</blockquote>');
                $quoteDepth = max(0, $quoteDepth);

                if ($quoteDepth === 0 && $pendingPhotos !== []) {
                    $flush();
                }

                continue;
            }

            if ($quoteDepth > 0) {
                $pendingPhotos[] = ['url' => $segment['src'], 'alt' => $segment['alt']];

                continue;
            }

            if ($buffer === '' && $prefixPending) {
                $actions[] = ['kind' => 'message', 'text' => Persian::rtl(trim($prefix))];
                $prefixPending = false;
            }

            $lastLine = $flush();

            $caption = $segment['alt'] !== '' ? $translator->translateTitle($segment['alt']) : $lastLine;

            $actions[] = [
                'kind' => 'photo',
                'url' => $segment['src'],
                'caption' => $caption === '' ? null : Persian::rtl($caption),
            ];
        }

        if ($buffer === '' && $prefixPending) {
            $actions[] = ['kind' => 'message', 'text' => Persian::rtl(trim($prefix))];
            $prefixPending = false;
        }

        $flush();

        return $actions;
    }

    private function segments(string $body): array
    {
        $parts = preg_split('#(<img\b[^>]*>)#i', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = [];

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (preg_match('#^<img\b#i', $part) === 1) {
                $alt = preg_match('#alt="([^"]*)"#i', $part, $m) === 1 ? $m[1] : '';
                $src = preg_match('#src="([^"]*)"#i', $part, $m) === 1 ? $m[1] : '';

                $out[] = ['type' => 'img', 'src' => $src, 'alt' => $alt];
                continue;
            }

            $out[] = ['type' => 'text', 'html' => $part];
        }

        return $out;
    }

    private function eventMessage(array $item): string
    {
        $event = $item['event'];
        $raw = $item['raw'] ?? [];
        $login = $item['login'];
        $actor = $login !== '' ? $this->profileLink($login) : '';
        $template = $this->labels['events'][$event] ?? $event;
        $labelName = (string) ($raw['label']['name'] ?? '');
        $labelColor = (string) ($raw['label']['color'] ?? '');

        $replace = [
            '{actor}' => $actor,
            '{label}' => $labelName !== '' ? $this->coloredLabelLink($labelName, $labelColor) : '',
            '{old}'   => (string) ($raw['rename']['from'] ?? ''),
            '{new}'   => (string) ($raw['rename']['to'] ?? ''),
            '{title}' => (string) ($raw['source']['issue']['title'] ?? ''),
        ];

        $text = strtr($template, $replace);

        if ($event === 'cross-referenced' && isset($raw['source']['issue']['html_url'])) {
            $text .= ' (<a href="' . $raw['source']['issue']['html_url'] . '">' . $raw['source']['issue']['html_url'] . '</a>)';
        }

        return Persian::rtl($text);
    }

    private function labelLink(string $label): string
    {
        $display = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if ($label === '') {
            return $display;
        }

        $reference = $this->labels['label_reference'] ?? [];
        $links = is_array($reference['links'] ?? null) ? $reference['links'] : [];
        $href = (string) ($links[$label] ?? '');

        if ($href === '') {
            $href = $this->labelSearchUrl($label);
        }

        return '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . $display . '</a>';
    }

    private function labelSearchUrl(string $label): string
    {
        $simple = preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $label) === 1;
        $encoded = $simple ? rawurlencode($label) : '%22' . urlencode($label) . '%22';

        return 'https://github.com/joomla/joomla-cms/pulls?q=is%3Apr+state%3Aopen+label%3A' . $encoded;
    }

    private function coloredLabelLink(string $name, string $color): string
    {
        $hex = ltrim($color, '#');

        if ($hex === '') {
            return $this->labelLink($name);
        }

        $icon = LabelColorIcon::forHex($hex);

        return $icon . ' <mark>' . $this->labelLink($name) . '</mark> ' . $icon;
    }

    private function header(string $login, string $association, string $createdAt): string
    {
        $name = $this->realName($login);
        $label = $this->labels['association'][$association] ?? '';
        $first = $label !== '' ? $label . ': ' . $name : $name;

        return Persian::rtl($first)
            . "\n\n" . Persian::rtl($this->profileLink($login))
            . "\n\n" . Persian::rtl(Persian::date($createdAt));
    }

    private function profileLink(string $login): string
    {
        return '<a href="https://github.com/' . $login . '">' . $login . '</a>';
    }

    private function realName(string $login): string
    {
        if (array_key_exists($login, $this->nameCache)) {
            return $this->nameCache[$login];
        }

        $user = $this->github->user($login);
        $name = trim((string) ($user['name'] ?? ''));

        if ($name === '') {
            $name = $login;
        }

        $this->nameCache[$login] = $name;
        $this->flushNames();

        return $name;
    }

    private function flushNames(): void
    {
        file_put_contents(
            $this->nameCachePath,
            json_encode($this->nameCache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n",
            LOCK_EX
        );
    }

    private function topicName(int $pr, string $rawTitle): string
    {
        $version = '';

        if (preg_match('#^\s*\[([^\]]+)\]#', $rawTitle, $m) === 1) {
            $version = $m[1];
        }

        $translated = $this->translator->translateTitle($rawTitle);
        $translated = preg_replace('#^\s*\[[^\]]+\]\s*#u', '', $translated) ?? $translated;

        return '[#' . $pr . '] - ' . ($version !== '' ? '[' . $version . '] ' : '') . trim($translated);
    }
}
