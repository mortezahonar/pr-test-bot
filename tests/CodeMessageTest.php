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

$expected = <<<'PHP'
if ($items) {
    $inputVars     = $app->getInput()->getArray();
    $validBranches = [];

    foreach ($items as $i => $item) {
        // Exclude items whose parent is missing from the menu.
        if ($item->level > 1 && !isset($validBranches[$item->parent_id])) {
            unset($items[$i]);
            continue;
        }

        $validBranches[$item->id] = true;

        $item->parent = false;
        $itemParams   = $item->getParams();
PHP;

$assert(
    $code === $expected,
    'the fixture must contain the exact code from PR 49185 without any changes'
);

fwrite(STDOUT, "OK: code message fixture exactly matches PR 49185.\n");