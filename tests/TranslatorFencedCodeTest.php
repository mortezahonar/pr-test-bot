<?php

declare(strict_types=1);

require __DIR__ . '/../src/TextGenerator.php';
require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/Translator.php';

final class FencedCodeUpperGenerator implements TextGenerator
{
    public function generate(string $system, string $userText, int $timeout = 60): string
    {
        // The code must be an atom by the time the generator sees it, so it
        // must survive this transformation untouched.
        return strtoupper($userText);
    }
}

$translator = new Translator(new FencedCodeUpperGenerator(), 'test');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$markdown = "Before\n\n```php\nint x = 1;\n\nsecond line\n```\n\nAfter";
$translated = $translator->translateBody($markdown);

$assert(
    str_contains($translated, '<pre><code class="language-php">int x = 1;' . "\n\n" . 'second line</code></pre>'),
    'Markdown fenced code must become an LTR-safe <pre><code> block with blank lines intact'
);
$assert(
    str_contains($translated, 'BEFORE') && str_contains($translated, 'AFTER'),
    'surrounding text must still be translated'
);
$assert(
    !str_contains($translated, 'INT X = 1;'),
    'code content must not be translated or cased'
);

$withInlineTag = "Before\n\n```php\nint x = 1;<br>\necho x;\n```\n\nAfter";
$withTagOutput = $translator->translateBody($withInlineTag);
$assert(
    str_contains($withTagOutput, '&lt;br&gt;'),
    'HTML-like text inside a fence must be escaped, not interpreted or rewritten'
);
$assert(
    !str_contains($translated, '<blockquote>'),
    'fenced code must not be treated as a blockquote'
);

$html = '<p>Before</p><pre><code class="language-php">echo &quot;x&quot;;' . "\n\n" . 'second line</code></pre><p>After</p>';
$translatedHtml = $translator->translateBody($html);

$assert(
    str_contains($translatedHtml, '<pre><code class="language-php">echo &quot;x&quot;;' . "\n\n" . 'second line</code></pre>'),
    'HTML <pre><code> block must be preserved verbatim'
);
$assert(
    str_contains($translatedHtml, 'BEFORE') && str_contains($translatedHtml, 'AFTER'),
    'HTML surrounding text must still be translated'
);
$assert(
    !str_contains($translatedHtml, 'ECHO'),
    'HTML code content must not be translated or cased'
);

$rtlSource = "مقدمه\n\n```php\necho 'x';\n\nsecond line\n```\n\nپس می‌گذرد";
$rtlLines = explode("\n", Persian::rtl($rtlSource));

$assert(
    str_starts_with($rtlLines[0], Persian::RLM),
    'Persian text outside a code block must start with RLM'
);
$assert($rtlLines[1] === '', 'blank line outside a code block must stay blank');
$assert(
    str_starts_with($rtlLines[2], "\u{200E}") && !str_starts_with($rtlLines[2], Persian::RLM),
    'fence line must start with LRM, not RLM'
);
$assert(
    str_starts_with($rtlLines[3], "\u{200E}"),
    'first code line must start with LRM'
);
$assert($rtlLines[4] === '', 'blank line inside a code block must stay blank');
$assert(
    str_starts_with($rtlLines[5], "\u{200E}"),
    'second code line must start with LRM'
);
$assert(
    str_starts_with($rtlLines[6], "\u{200E}"),
    'closing fence line must start with LRM'
);
$assert($rtlLines[7] === '', 'blank line after a code block must stay blank');
$assert(
    str_starts_with($rtlLines[8], Persian::RLM),
    'Persian text after a code block must start with RLM'
);

$preSource = "مقدمه\n\n<pre><code class=\"language-php\">echo 'x';\n\nsecond line\n</code></pre>\n\nپس می‌گذرد";
$preLines = explode("\n", Persian::rtl($preSource));

$assert(
    str_starts_with($preLines[2], "\u{200E}") && !str_starts_with($preLines[2], Persian::RLM),
    'HTML <pre> opening line must start with LRM, not RLM'
);
$assert(
    str_starts_with($preLines[3], "\u{200E}"),
    'HTML <pre> code line must start with LRM'
);
$assert($preLines[4] === '', 'blank line inside HTML <pre> must stay blank');
$assert(
    str_starts_with($preLines[5], "\u{200E}"),
    'HTML <pre> second code line must start with LRM'
);
$assert(
    str_starts_with($preLines[6], "\u{200E}"),
    'HTML <pre> closing line must start with LRM'
);
$assert(
    str_starts_with($preLines[8], Persian::RLM),
    'Persian text after an HTML <pre> block must start with RLM'
);

fwrite(STDOUT, "OK: fenced code blocks stay LTR-isolated and are not translated.\n");