<?php

declare(strict_types=1);

require __DIR__ . '/../src/TextGenerator.php';
require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/Translator.php';
require __DIR__ . '/../src/PrService.php';

final class BlockQuoteEchoGenerator implements TextGenerator
{
    public function generate(string $system, string $userText, int $timeout = 60): string
    {
        return $userText;
    }
}

$translator = new Translator(new BlockQuoteEchoGenerator(), 'test');
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$quoted = $translator->translateBody(
    '<p>Before</p><blockquote><p>Quoted text</p></blockquote><p>After</p>'
);

$assert(str_contains($quoted, '<blockquote>'), 'quote opening tag must be kept');
$assert(str_contains($quoted, '</blockquote>'), 'quote closing tag must be kept');
$assert(str_contains($quoted, 'Quoted text'), 'quote text must be present');
$assert(str_contains($quoted, 'Before') && str_contains($quoted, 'After'), 'surrounding text must be present');

$markdown = $translator->translateBody("> quoted line\n> second\n\nafter");
$assert(str_contains($markdown, '<blockquote>'), 'Markdown quote must become a blockquote');
$assert(str_contains($markdown, 'quoted line'), 'Markdown quote text must be present');
$assert(str_contains($markdown, 'second'), 'continued Markdown quote line must be present');

$open = strpos($markdown, '<blockquote>');
$close = strpos($markdown, '</blockquote>');
$after = strpos($markdown, 'after');
$assert($open !== false && $close !== false && $after !== false && $open < $close && $close < $after, 'text after a Markdown quote must stay outside');

$fenced = $translator->translateBody("```\n> not a quote\n```\nafter");
$assert(!str_contains($fenced, '<blockquote>'), 'fenced code must not be treated as a quote');

$nested = $translator->translateBody("> > nested");
$assert(str_contains($nested, '<blockquote>') && str_contains($nested, 'nested'), 'nested quote must be flattened');

$service = (new ReflectionClass(PrService::class))->newInstanceWithoutConstructor();
$translatorProperty = new ReflectionProperty(PrService::class, 'translator');
$translatorProperty->setAccessible(true);
$translatorProperty->setValue($service, new Translator(new BlockQuoteEchoGenerator(), 'test'));

$method = new ReflectionMethod(PrService::class, 'bodyActions');
$method->setAccessible(true);

$actions = $method->invoke(
    $service,
    '<blockquote><p>Before image</p><img src="https://example.test/quote.png"><p>After image</p></blockquote>',
    ''
);

$assert(count($actions) === 2, 'quote with an image must produce one message and one photo');
$assert(($actions[0]['kind'] ?? null) === 'message', 'quote text must be one message');
$assert(str_contains((string) ($actions[0]['text'] ?? ''), 'Before image'), 'first quote part must be present');
$assert(str_contains((string) ($actions[0]['text'] ?? ''), 'After image'), 'last quote part must be present');
$assert(($actions[1]['kind'] ?? null) === 'photo', 'quote image must follow the quote message');
$assert(($actions[1]['url'] ?? null) === 'https://example.test/quote.png', 'quote image url must be preserved');

$quoteMessage = (string) ($actions[0]['text'] ?? '');
$assert(
    str_contains($quoteMessage, '<blockquote>') && str_contains($quoteMessage, '</blockquote>'),
    'quote tags must stay in one message when it contains an image'
);

fwrite(STDOUT, "OK: blockquotes stay intact and images inside them do not split the quote.\n");