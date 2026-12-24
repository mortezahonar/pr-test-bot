<?php

declare(strict_types=1);

$text = file_get_contents(__DIR__ . '/../data/code_message.txt');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(preg_match('#```php\n(.*?)\n```#s', $text, $m) === 1, 'the fixture must contain a PHP code fence');

$code = $m[1];

$assert(
    str_starts_with($code, "if (\$items) {\n"),
    'the code block must start at the first column'
);
$assert(
    str_contains($code, "    \$inputVars = \$app->getInput()->getArray();\n"),
    'the assignment must be indented four spaces'
);
$assert(
    str_contains($code, "        if (\$item->level > 1 && !isset(\$branchIds[\$item->parent_id])) {\n"),
    'the nested condition must be indented eight spaces'
);
$assert(
    str_contains($code, "        \$itemParams = \$item->getParams();\n"),
    'the assignment must use one space before the equals sign'
);

fwrite(STDOUT, "OK: code message fixture is PSR-12 formatted.\n");