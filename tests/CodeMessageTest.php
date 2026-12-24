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
    . "                \$inputVars = \$app->getInput()->getArray();\n"
    . "//add\n"
    . "                \$branchIds = [];\n"
    . "\n"
    . "                foreach (\$items as \$i => \$item) {\n"
    . "                    // Check the branch before applying the module's start level.\n"
    . "                    if (\$item->level > 1 && !isset(\$branchIds[\$item->parent_id])) {\n"
    . "                        unset(\$items[\$i]);\n"
    . "                        continue;\n"
    . "                    }\n"
    . "\n"
    . "                    \$branchIds[\$item->id] = true;\n"
    . "//end\n"
    . "                    \$item->parent = false;\n"
    . "                    \$itemParams   = \$item->getParams();";

$assert(
    $code === $expected,
    'the fixture must contain the exact code from the PR comment without any changes'
);

fwrite(STDOUT, "OK: code message fixture exactly matches PR comment.\n");