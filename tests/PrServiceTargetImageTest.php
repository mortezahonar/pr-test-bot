<?php

declare(strict_types=1);

require __DIR__ . '/../src/PrService.php';

$service = (new ReflectionClass(PrService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(PrService::class, 'collectImages');
$method->setAccessible(true);
$actions = [['kind' => 'message', 'text' => 'body']];
$method->invokeArgs($service, [&$actions, '<p>Text</p><img src="https://example.test/discussion.png">']);

if (($actions[1]['kind'] ?? null) !== 'photo' || ($actions[1]['url'] ?? null) !== 'https://example.test/discussion.png') {
    fwrite(STDERR, "FAIL: initial discussion images must become separate photo actions\n");
    exit(1);
}

fwrite(STDOUT, "OK: initial issue/discussion image action is separate and ordered.\n");
