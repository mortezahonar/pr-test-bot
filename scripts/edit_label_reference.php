<?php

declare(strict_types=1);

$referencePath = __DIR__ . '/../data/label_reference.json';
$reference = json_decode((string) file_get_contents($referencePath), true);
if (!is_array($reference) || !is_array($reference['labels'] ?? null)) {
    throw new RuntimeException('Invalid label reference data.');
}

$options = getopt('', ['name:', 'description:']);
$name = trim((string) ($options['name'] ?? ''));
$description = trim((string) ($options['description'] ?? ''));

if ($name === '' || $description === '') {
    throw new RuntimeException('Both --name and --description are required.');
}

$found = false;
foreach ($reference['labels'] as &$label) {
    if ((string) ($label['name'] ?? '') !== $name) {
        continue;
    }

    $label['description_fa'] = $description;
    $found = true;
    break;
}
unset($label);

if (!$found) {
    $reference['labels'][] = [
        'name' => $name,
        'description_fa' => $description,
    ];
}

file_put_contents(
    $referencePath,
    json_encode($reference, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n",
    LOCK_EX
);

fwrite(STDOUT, $found ? "label updated\n" : "label added\n");
