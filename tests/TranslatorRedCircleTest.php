<?php

declare(strict_types=1);

require __DIR__ . '/../src/TextGenerator.php';
require __DIR__ . '/../src/Persian.php';
require __DIR__ . '/../src/Translator.php';

final class RedCircleEchoGenerator implements TextGenerator
{
    public function generate(string $system, string $userText, int $timeout = 60): string
    {
        return $userText;
    }
}

$translator = new Translator(new RedCircleEchoGenerator(), 'test');
$translated = $translator->translateBody('<p>Tests failed :red_circle:</p>');

if (!str_contains($translated, '🔴') || str_contains($translated, 'red_circle')) {
    fwrite(STDERR, "FAIL: :red_circle: must be restored as 🔴\n");
    exit(1);
}

fwrite(STDOUT, "OK: red_circle is restored as 🔴.\n");
