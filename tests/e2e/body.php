<?php

// Prints one of the exact SeoMatch request bodies: php tests/e2e/body.php DRAFT

declare(strict_types=1);

require __DIR__ . '/../Fixtures/SeoMatchCalls.php';

$name = $argv[1] ?? '';
if ($name === 'png') {
    echo \Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls::png();
    exit(0);
}

$constant = \Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls::class . '::' . $name;
if (!preg_match('/^[A-Z_]+$/', $name) || !defined($constant)) {
    fwrite(STDERR, "Unknown body {$name}\n");
    exit(1);
}

$value = constant($constant);
echo is_string($value) ? $value : '';
