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
    str_contains($code, "    \$inputVars     = \$app->getInput()->getArray();\n"),
    'the inputVars assignment must use aligned spacing'
);
$assert(
    str_contains($code, "    \$validBranches = [];\n"),
    'the validBranches array must be declared'
);
$assert(
    str_contains($code, "        // Exclude items whose parent is missing from the menu.\n"),
    'the exclusion comment must be present'
);
$assert(
    str_contains($code, "        \$validBranches[\$item->id] = true;\n"),
    'the branch must be marked valid'
);
$assert(
    str_contains($code, "        \$itemParams   = \$item->getParams();\n"),
    'the itemParams assignment must use aligned spacing'
);

fwrite(STDOUT, "OK: code message fixture matches the PR 49185 code.\n");