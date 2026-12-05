<?php

declare(strict_types=1);

require __DIR__ . '/../src/TextGenerator.php';
require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/Translator.php';
require __DIR__ . '/../src/PrService.php';

$generator = new class implements TextGenerator {
    public function generate(string $system, string $userText, int $timeout = 60): string
    {
        return $userText;
    }
};
$translator = new Translator($generator, 'test prompt');
$service = (new ReflectionClass(PrService::class))->newInstanceWithoutConstructor();
$translatorProperty = new ReflectionProperty(PrService::class, 'translator');
$translatorProperty->setAccessible(true);
$translatorProperty->setValue($service, $translator);
$method = new ReflectionMethod(PrService::class, 'bodyActions');
$method->setAccessible(true);
$actions = $method->invoke($service, '<p>Before image</p><img src="https://example.test/inline.png"><p>After image</p>', 'Title\n\n');

if (count($actions) !== 3
    || ($actions[0]['kind'] ?? null) !== 'message'
    || ($actions[1]['kind'] ?? null) !== 'photo'
    || ($actions[1]['url'] ?? null) !== 'https://example.test/inline.png'
    || ($actions[2]['kind'] ?? null) !== 'message'
    || strpos((string) ($actions[0]['text'] ?? ''), 'Before image') === false
    || strpos((string) ($actions[2]['text'] ?? ''), 'After image') === false
) {
    fwrite(STDERR, "FAIL: inline body image must be sent between the surrounding text messages\n");
    exit(1);
}

fwrite(STDOUT, "OK: inline initial body image action preserves its position.\n");
