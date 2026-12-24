<?php

declare(strict_types=1);

final class Translator
{
    private const L = "\u{27E6}";
    private const R = "\u{27E7}";
    private const PR_URL_BASE = 'https://github.com/joomla/joomla-cms/pull/';
    private const AI_POLICY_URL = 'https://developer.joomla.org/generative-ai-policy.html';
    private const AI_POLICY_TRANSLATION_URL = 'https://t.me/Joomla_PR_test/211';

    /**
     * The only tags Telegram accepts in HTML mode. Any other tag found in the
     * source is text the author was talking about, not markup to render.
     */
    private const RENDERED_TAGS = [
        'a', 'b', 'blockquote', 'code', 'del', 'em', 'i', 'ins', 'pre', 's',
        'span', 'strike', 'strong', 'tg-emoji', 'tg-spoiler', 'u',
    ];

    /** @var array<int, array{type:string, data:array}> */
    private array $atoms = [];
    /** @var array<string, ?string> */
    private array $referenceCache = [];

    public function __construct(
        private TextGenerator $generator,
        private string $systemPrompt,
        private string $glossary = '',
        private bool $linkCommitHashes = true,
        private ?Closure $referenceResolver = null
    ) {
    }

    public function translateTitle(string $text): string
    {
        return $this->translate($text, false, false, false);
    }

    /**
     * Translate a GitHub comment/body HTML into Telegram HTML.
     * Images are removed here and handled by the caller (sendPhoto).
     */
    public function translateBody(string $html): string
    {
        $htmlInput = $this->looksLikeHtml($html);
        $source = $htmlInput ? $html : $this->markdownBlockquotesToHtml($html);

        return $this->translate($source, true, $htmlInput);
    }

    private function translate(
        string $source,
        bool $markup,
        bool $htmlInput = false,
        bool $normalize = true
    ): string {
        $source = trim($source);

        if ($source === '') {
            return '';
        }

        $this->atoms = [];
        $source = $this->protectCodeBlocks($source, $htmlInput);

        if ($normalize) {
            $source = $this->normalize($source);
        }

        $protected = $this->protectMarkup($source);

        if (trim($protected) === '') {
            return '';
        }

        $translated = $this->generator->generate($this->systemPrompt(), $protected);
        $restored = $this->restore($translated);

        if ($markup) {
            $restored = $this->postProcess($restored);
        }

        return trim($restored);
    }

    private function systemPrompt(): string
    {
        $prompt = $this->systemPrompt;

        if ($this->glossary !== '') {
            $prompt .= "\n\n" . $this->glossary;
        }

        return $prompt;
    }

    private function normalize(string $html): string
    {
        $s = $html;
        $s = str_replace("\r\n", "\n", $s);
        $s = preg_replace('#<br\s*/?>#i', "\n", $s) ?? $s;
        $s = preg_replace('#<hr\s*/?>#i', "\n[[HR]]\n", $s) ?? $s;
        $s = preg_replace('#</p>\s*<p[^>]*>#i', "\n\n", $s) ?? $s;
        $s = preg_replace('#<p[^>]*>#i', '', $s) ?? $s;
        $s = str_replace('</p>', "\n", $s);
        $s = preg_replace('#</?sub>#i', '', $s) ?? $s;
        $s = preg_replace('#</?(b|strong|i|em|u|s|del|ins|details|summary|tt)>#i', '', $s) ?? $s;
        $s = preg_replace('#\n{3,}#', "\n\n", $s) ?? $s;

        return trim($s);
    }

    private function looksLikeHtml(string $text): bool
    {
        return preg_match('/<(?:p|div|blockquote|img|ul|ol|table|h[1-6]|pre|figure)\b/i', $text) === 1;
    }

    private function markdownBlockquotesToHtml(string $text): string
    {
        $lines = explode("\n", $text);
        $out = [];
        $quote = null;
        $fence = null;

        $closeQuote = static function () use (&$out, &$quote): void {
            if ($quote === null) {
                return;
            }

            $out[] = '<blockquote>' . implode("\n", $quote) . '</blockquote>';
            $quote = null;
        };

        foreach ($lines as $line) {
            if ($fence !== null) {
                $out[] = $line;

                if (preg_match('/^' . $fence . '\s*$/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }

            if (preg_match('/^(\s*)(```|~~~)/', $line, $m) === 1) {
                if ($quote !== null) {
                    $closeQuote();
                }

                $fence = preg_quote($m[2], '/');
                $out[] = $line;

                continue;
            }

            if (preg_match('/^ {0,3}((?:[>][ \t]*)+)(.*)$/', $line, $m) === 1) {
                if ($quote === null) {
                    $quote = [];
                }

                $quote[] = $m[2];

                continue;
            }

            if ($quote !== null) {
                $closeQuote();
            }

            $out[] = $line;
        }

        $closeQuote();

        return implode("\n", $out);
    }

    /**
     * Protect an HTML <pre>...</pre> block as one atom. GitHub renders
     * fenced code this way when the body is HTML; the whole block stays
     * untranslated and keeps its original markup/blank lines.
     */
    private function protectPreBlocks(string $s): string
    {
        return preg_replace_callback('#<pre\b[^>]*>.*?</pre\s*>#is', function (array $m): string {
            return $this->atom('pre_html', ['html' => $m[0]]);
        }, $s) ?? $s;
    }

    /**
     * Protect a Markdown fenced code block (```/~~~) as one atom.
     *
     * The opening line may carry an info string (usually the language); the
     * closing fence must use the same character and be at least as long.
     * An unclosed fence consumes the rest of the input, as CommonMark does.
     */
    private function protectFencedBlocks(string $s): string
    {
        $lines = explode("\n", $s);
        $out = [];
        $i = 0;
        $count = count($lines);

        while ($i < $count) {
            if (preg_match('/^([ \t]{0,3})(`{3,}|~{3,})(.*)$/', $lines[$i], $m) === 1) {
                $fence = $m[2];
                $info = trim($m[3]);
                $j = $i + 1;
                $code = [];
                $closed = false;

                while ($j < $count) {
                    if (
                        preg_match(
                            '/^[ \t]{0,3}' . preg_quote($fence[0], '/') . '{' . strlen($fence) . ',}[ \t]*$/',
                            $lines[$j]
                        ) === 1
                    ) {
                        $closed = true;
                        break;
                    }

                    $code[] = $lines[$j];
                    $j++;
                }

                $out[] = $this->atom('fence', [
                    'text' => implode("\n", $code),
                    'lang' => $this->fenceLanguage($info),
                ]);
                $i = $closed ? $j + 1 : $count;

                continue;
            }

            $out[] = $lines[$i];
            $i++;
        }

        return implode("\n", $out);
    }

    private function fenceLanguage(string $info): string
    {
        if ($info === '') {
            return '';
        }

        $parts = preg_split('/\s+/', $info) ?: [];
        $lang = trim((string) ($parts[0] ?? ''), '`~');

        return preg_match('/^[A-Za-z0-9_+#.-]+$/', $lang) === 1 ? $lang : '';
    }

    /**
     * Protect code blocks before normalize() can rewrite tags or collapse
     * blank lines inside them. Markdown fences and HTML <pre> blocks are
     * atoms; the rest of protectMarkup() handles the surrounding markup.
     */
    private function protectCodeBlocks(string $s, bool $htmlInput): string
    {
        if ($htmlInput) {
            $s = $this->protectPreBlocks($s);
            $s = $this->protectFencedBlocks($s);
        } else {
            $s = $this->protectFencedBlocks($s);
            $s = $this->protectPreBlocks($s);
        }

        return $s;
    }

    private function protectMarkup(string $s): string
    {
        // Keep blockquote boundaries as placeholders: the provider translates
        // the quoted text, but Telegram still receives a real quote.
        $s = preg_replace_callback('#<blockquote\b[^>]*>#i', function (array $m): string {
            return $this->atom('quote_open', []);
        }, $s) ?? $s;

        $s = preg_replace_callback('#</blockquote>#i', function (array $m): string {
            return $this->atom('quote_close', []);
        }, $s) ?? $s;

        // Joomla's documentation section is fixed; only its four checkbox
        // states come from the PR. Protect the complete section as one atom.
        $s = preg_replace_callback(
            '~(?mi)^### Link to documentations[ \t]*\n[ \t]*Please select:[ \t]*\n'
            . '[ \t]*(?:\n[ \t]*)*-[ \t]*\[(?<guide_link>[ xX])\][ \t]*Documentation link for guide\.joomla\.org:[ \t]*(?:<link>)?[ \t]*\n'
            . '[ \t]*(?:\n[ \t]*)*-[ \t]*\[(?<guide_none>[ xX])\][ \t]*No documentation changes for guide\.joomla\.org needed[ \t]*\n'
            . '[ \t]*(?:\n[ \t]*)*-[ \t]*\[(?<manual_link>[ xX])\][ \t]*Pull Request link for manual\.joomla\.org:[ \t]*(?:<link>)?[ \t]*\n'
            . '[ \t]*(?:\n[ \t]*)*-[ \t]*\[(?<manual_none>[ xX])\][ \t]*No documentation changes for manual\.joomla\.org needed[ \t]*(?=$)~',
            function (array $m): string {
                return $this->atom('documentation_block', [
                    'guide_link'  => strtolower($m['guide_link']) === 'x',
                    'guide_none'  => strtolower($m['guide_none']) === 'x',
                    'manual_link' => strtolower($m['manual_link']) === 'x',
                    'manual_none' => strtolower($m['manual_none']) === 'x',
                ]);
            },
            $s
        ) ?? $s;

        // The Joomla PR template starts with a fixed resolve line followed by
        // the AI-policy checklist. Protect the whole pair so the provider
        // cannot move the checklist between words or remove its PR number.
        $s = preg_replace_callback(
            '~(?mi)^Pull Request resolves #[ \t]*(?<pr>\d*)[ \t]*\.[ \t]*\n[ \t]*\n'
            . '[ \t]*(?:[-*][ \t]*)?\[(?<checked>[ xX])\][ \t]*'
            . 'I read the \[Generative AI policy\]\(https://developer\.joomla\.org/generative-ai-policy\.html\)'
            . '[ \t]+and my contribution is either not created with the help of AI or is compatible with the policy and GNU/GPL 2 or later\.[ \t]*$~',
            function (array $m): string {
                return $this->atom('ai_policy_block', [
                    'pr'      => $m['pr'],
                    'checked' => strtolower($m['checked']) === 'x',
                ]);
            },
            $s
        ) ?? $s;

        // Joomla's PR template has one fixed AI-policy checklist line. Keep
        // its state from the source PR, but do not let the translator rewrite
        // the sentence or its two policy links.
        $s = preg_replace_callback(
            '~(?mi)^(?<prefix>[ \t]*(?:[-*][ \t]*)?)\[(?<checked>[ xX])\][ \t]*'
            . 'I read the \[Generative AI policy\]\(https://developer\.joomla\.org/generative-ai-policy\.html\)'
            . '[ \t]+and my contribution is either not created with the help of AI or is compatible with the policy and GNU/GPL 2 or later\.[ \t]*$~',
            function (array $m): string {
                return $this->atom('ai_policy', [
                    'prefix'  => $m['prefix'],
                    'checked' => strtolower($m['checked']) === 'x',
                ]);
            },
            $s
        ) ?? $s;

        // Markdown links and images come from GitHub, which renders Markdown;
        // Telegram does not. Without this the URL inside "[text](url)" is
        // turned into an anchor of its own and the link ends up broken. A
        // markdown image becomes a link to the image, because the photo itself
        // is collected from HTML <img> tags by the caller.
        $s = preg_replace_callback('#!?\[([^\]\n]*)\]\((https?://[^\s)]+)\)#i', function (array $m): string {
            $label = $m[1] === '' ? $m[2] : $m[1];

            return '<a href="' . $m[2] . '">' . $label . '</a>';
        }, $s) ?? $s;

        // images (kept as atoms; sent separately)
        $s = preg_replace_callback('#<img\b[^>]*>#i', function (array $m): string {
            $alt = preg_match('#alt="([^"]*)"#i', $m[0], $a) === 1 ? $a[1] : '';
            $src = preg_match('#src="([^"]*)"#i', $m[0], $a) === 1 ? $a[1] : '';

            return $this->atom('img', ['src' => $src, 'alt' => $alt]);
        }, $s) ?? $s;

        // opening anchors
        $s = preg_replace_callback('#<a\s+[^>]*href="([^"]*)"[^>]*>#i', function (array $m): string {
            return $this->atom('linkopen', ['href' => $m[1]]);
        }, $s) ?? $s;

        // closing anchors
        $s = preg_replace_callback('#</a>#i', function (): string {
            return $this->atom('linkclose', []);
        }, $s) ?? $s;

        // code spans (content is never translated)
        $s = preg_replace_callback('#<code>(.*?)</code>#is', function (array $m): string {
            return $this->atom('code', ['text' => html_entity_decode($m[1], ENT_QUOTES)]);
        }, $s) ?? $s;

        // GitHub stores this emoji as a shortcode, while its web UI renders ✅.
        // Protect only this shortcode so the translator cannot rewrite it.
        $s = preg_replace_callback('/:white_check_mark:/', function (): string {
            return $this->atom('emoji', ['text' => '✅']);
        }, $s) ?? $s;

        // GitHub stores a failed test status as this shortcode, while its web UI renders 🔴.
        // Protect it so the translator cannot rewrite it.
        $s = preg_replace_callback('/:red_circle:/', function (): string {
            return $this->atom('emoji', ['text' => '🔴']);
        }, $s) ?? $s;

        // mentions
        $s = preg_replace_callback('#@([A-Za-z0-9](?:[A-Za-z0-9-]{0,38}))#', function (array $m): string {
            return $this->atom('mention', ['login' => $m[1]]);
        }, $s) ?? $s;

        // HTML entities written literally in the source
        $s = preg_replace_callback('~&(?:[a-zA-Z]+|#[0-9]+);~', function (array $m): string {
            return $this->atom('entity', ['text' => $m[0]]);
        }, $s) ?? $s;

        // bare URLs
        $s = preg_replace_callback('#https?://[^\s<>"\]]+#i', function (array $m): string {
            return $this->atom('url', ['url' => rtrim($m[0], '.,;:)')]);
        }, $s) ?? $s;

        // A numeric GitHub reference such as #123 denotes Joomla PR #123.
        // Protect it after code, anchors, and bare URLs so those are not
        // modified.
        $s = preg_replace_callback('~(?<![A-Za-z0-9_])#(?<number>[0-9]+)\b~', function (array $m): string {
            $url = $this->resolveReference($m['number']);

            return $url === null ? $m[0] : $this->atom('pr_ref', ['number' => $m['number'], 'url' => $url]);
        }, $s) ?? $s;

        // commit hashes
        $s = preg_replace_callback('#\b[0-9a-f]{40}\b#', function (array $m): string {
            return $this->atom('hash', ['hash' => $m[0]]);
        }, $s) ?? $s;

        // Anything left that looks like a tag cannot be rendered by Telegram:
        // the author was naming it, so escape it and keep it readable instead
        // of letting Telegram reject the whole message.
        $s = preg_replace_callback('#</?([a-zA-Z][a-zA-Z0-9-]*)(?:\s[^<>]*)?/?>#', function (array $m): string {
            if (in_array(strtolower($m[1]), self::RENDERED_TAGS, true)) {
                return $m[0];
            }

            return $this->atom('plain', ['text' => $m[0]]);
        }, $s) ?? $s;

        return $s;
    }

    private function restore(string $s): string
    {
        $pattern = '#' . self::L . '(\d+)' . self::R . '#u';

        return preg_replace_callback($pattern, function (array $m): string {
            $atom = $this->atoms[(int) $m[1]] ?? null;

            if ($atom === null) {
                return '';
            }

            return $this->render($atom);
        }, $s) ?? $s;
    }

    private function render(array $atom): string
    {
        $data = $atom['data'];

        switch ($atom['type']) {
            case 'linkopen':
                return '<a href="' . $this->esc($data['href']) . '">';
            case 'linkclose':
                return '</a>';
            case 'code':
                return '<code>' . $this->esc($data['text']) . '</code>';
            case 'pre_html':
                // Original HTML block: keep its markup and escaping intact.
                return (string) $data['html'];
            case 'fence':
                $lang = (string) ($data['lang'] ?? '');

                if (preg_match('/^[A-Za-z0-9_+#.-]+$/', $lang) !== 1) {
                    $lang = '';
                }

                $class = $lang === '' ? '' : ' class="language-' . $this->esc($lang) . '"';

                return '<pre><code' . $class . '>' . $this->esc((string) $data['text']) . '</code></pre>';
            case 'emoji':
                return $data['text'];
            case 'pr_ref':
                return '<a href="' . $this->esc($data['url']) . '">#' . $data['number'] . '</a>';
            case 'documentation_block':
                $checkbox = static fn (bool $checked): string => $checked ? '[x]' : '[ ]';

                return "\n<b>پیوند به مستندات</b>\n\n"
                    . 'لطفاً انتخاب کنید:' . "\n\n"
                    . '- ' . $checkbox($data['guide_link']) . ' پیوند مستندات برای guide.joomla.org:' . "\n\n"
                    . '- ' . $checkbox($data['guide_none']) . ' نیازی به تغییر مستندات برای guide.joomla.org نیست' . "\n\n"
                    . '- ' . $checkbox($data['manual_link']) . ' پیوند Pull Request برای manual.joomla.org:' . "\n\n"
                    . '- ' . $checkbox($data['manual_none']) . ' نیازی به تغییر مستندات برای manual.joomla.org نیست' . "\n";
            case 'ai_policy_block':
                $checkbox = $data['checked'] ? 'x' : ' ';
                $separator = Persian::separator();

                $pr = $this->referenceLabel($data['pr']);

                return "\nدرخواست ادغام (Pull Request) شماره " . $pr . " را حل میکند.\n\n"
                    . $separator . "\n"
                    . '- [' . $checkbox . '] '
                    . '<a href="' . self::AI_POLICY_URL . '">سیاست هوش مصنوعی مولد</a>'
                    . ' را مطالعه کردم و مشارکت من یا با کمک هوش مصنوعی ایجاد نشده است و یا با '
                    . '<a href="' . self::AI_POLICY_TRANSLATION_URL . '">این سیاست</a>'
                    . ' و مجوز GNU/GPL نسخه ۲ یا بالاتر سازگار است.' . "\n"
                    . $separator . "\n";
            case 'ai_policy':
                $checkbox = $data['checked'] ? 'x' : ' ';

                return "\n" . $data['prefix'] . '[' . $checkbox . '] '
                    . '<a href="' . self::AI_POLICY_URL . '">سیاست هوش مصنوعی مولد</a>'
                    . ' را مطالعه کردم و مشارکت من یا با کمک هوش مصنوعی ایجاد نشده است و یا با '
                    . '<a href="' . self::AI_POLICY_TRANSLATION_URL . '">این سیاست</a>'
                    . ' و مجوز GNU/GPL نسخه ۲ یا بالاتر سازگار است.'
                    . "\n";
            case 'entity':
                return '<code>' . $this->esc($data['text']) . '</code>';
            case 'plain':
                // A tag Telegram cannot render: show it as text, not as markup.
                return $this->esc($data['text']);
            case 'mention':
                $login = $data['login'];

                return '<a href="https://github.com/' . $login . '">@' . $login . '</a>';
            case 'url':
                $url = $data['url'];

                return '<a href="' . $this->esc($url) . '">' . $this->esc($url) . '</a>';
            case 'hash':
                if ($this->linkCommitHashes) {
                    return '<a href="https://github.com/joomla/joomla-cms/commit/' . $data['hash'] . '">'
                        . substr($data['hash'], 0, 7) . '</a>';
                }

                return $this->esc($data['hash']);
            case 'img':
                return '';
            case 'quote_open':
                return '<blockquote>';
            case 'quote_close':
                return '</blockquote>';
        }

        return '';
    }

    private function postProcess(string $s): string
    {
        $s = str_replace('[[HR]]', Persian::separator(), $s);

        if (substr_count($s, '<blockquote') !== substr_count($s, '</blockquote>')) {
            $s = preg_replace('#</?blockquote\b[^>]*>#i', '', $s) ?? $s;
        }

        $s = $this->collapseBlankLines($s);
        $s = $this->tidyTags($s);

        return trim($s);
    }

    private function collapseBlankLines(string $s): string
    {
        $lines = explode("\n", $s);
        $out = [];
        $blank = 0;
        $inPre = false;

        foreach ($lines as $line) {
            if ($inPre) {
                // Code blocks keep their blank lines; only the prose around
                // them is collapsed.
                $out[] = $line;

                if (preg_match('#</pre\s*>#i', $line) === 1) {
                    $inPre = false;
                }

                continue;
            }

            if (preg_match('#<pre\b#i', $line) === 1) {
                $inPre = true;
                $out[] = $line;

                if (preg_match('#</pre\s*>#i', $line) === 1) {
                    $inPre = false;
                }

                continue;
            }

            if (trim($line) === '') {
                $blank++;
                if ($blank > 1) {
                    continue;
                }
            } else {
                $blank = 0;
            }

            $out[] = $line;
        }

        return implode("\n", $out);
    }

    private function tidyTags(string $s): string
    {
        // Avoid nested/mismatched anchor tags produced by the model.
        $s = preg_replace('#(<a [^>]*>)\s*(<a [^>]*>)#', '$1', $s) ?? $s;
        $s = preg_replace('#(</a>)\s*(</a>)#', '$1', $s) ?? $s;

        return $s;
    }

    private function atom(string $type, array $data): string
    {
        $id = count($this->atoms);
        $this->atoms[$id] = ['type' => $type, 'data' => $data];

        return self::L . $id . self::R;
    }

    private function referenceLabel(string $number): string
    {
        if ($number === '') {
            return '#';
        }

        $url = $this->resolveReference($number);

        return $url === null
            ? '#' . $number
            : '<a href="' . $this->esc($url) . '">#' . $number . '</a>';
    }

    private function resolveReference(string $number): ?string
    {
        if (array_key_exists($number, $this->referenceCache)) {
            return $this->referenceCache[$number];
        }

        if ($this->referenceResolver === null) {
            return $this->referenceCache[$number] = null;
        }

        try {
            return $this->referenceCache[$number] = ($this->referenceResolver)((int) $number);
        } catch (Throwable) {
            return $this->referenceCache[$number] = null;
        }
    }

    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
