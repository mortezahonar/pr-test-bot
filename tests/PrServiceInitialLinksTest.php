<?php

declare(strict_types=1);

require __DIR__ . '/../src/PrService.php';

$service = (new ReflectionClass(PrService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod(PrService::class, 'initialLinks');
$method->setAccessible(true);

$links = $method->invoke($service, 1234);
$expected = '<a href="https://issues.joomla.org/tracker/joomla-cms/1234">https://issues.joomla.org/tracker/joomla-cms/1234</a>' . "\n"
    . '<a href="https://github.com/joomla/joomla-cms/pull/1234">https://github.com/joomla/joomla-cms/pull/1234</a>';

if ($links !== $expected) {
    fwrite(STDERR, "FAIL: tracker and GitHub links must be consecutive and ordered\n");
    exit(1);
}

fwrite(STDOUT, "OK: initial tracker and GitHub links are ordered correctly.\n");
