<?php

declare(strict_types=1);

$text = file_get_contents(__DIR__ . '/../data/code_message.txt');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$assert(preg_match('#```php\n(.*?)```#s', $text, $m) === 1, 'the fixture must contain a PHP code fence');

$code = $m[1];

$expected = "            if (\$items) {\n"
    . "                \$inputVars     = \$app->getInput()->getArray();\n"
    . "                \$validBranches = [];\n"
    . "\n"
    . "                foreach (\$items as \$i => \$item) {\n"
    . "                    // Exclude items whose parent is missing from the menu.\n"
    . "                    if (\$item->level > 1 && !isset(\$validBranches[\$item->parent_id])) {\n"
    . "                        unset(\$items[\$i]);\n"
    . "                        continue;\n"
    . "                    }\n"
    . "\n"
    . "                    \$validBranches[\$item->id] = true;\n"
    . "\n"
    . "                    \$item->parent = false;\n"
    . "                    \$itemParams   = \$item->getParams();\n"
    . "\n";

$assert(
    $code === $expected,
    'the fixture must contain the exact code from the GitHub API without any changes'
);

fwrite(STDOUT, "OK: code message fixture exactly matches GitHub API.\n");