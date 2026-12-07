<?php

// Checks the events tests/e2e/endpoint.php recorded: php tests/e2e/assert-events.php <events.jsonl>

declare(strict_types=1);

require __DIR__ . '/../Fixtures/SeoMatchCalls.php';

use Kemavo\SeoMatch\Tests\Fixtures\SeoMatchCalls;

$lines = file($argv[1] ?? '', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$actual = array_map(static fn (string $line): mixed => json_decode($line, true, 512, JSON_THROW_ON_ERROR), $lines === false ? [] : $lines);

$created = [
    'organizationId' => SeoMatchCalls::ORGANIZATION_ID,
    'projectId' => SeoMatchCalls::PROJECT_ID,
    'userId' => SeoMatchCalls::USER_ID,
];
$cover = [
    'name' => SeoMatchCalls::IMAGE_NAME,
    'type' => 'Header',
    'bytes' => sha1(SeoMatchCalls::png()),
    'mimeType' => 'image/png',
    'extension' => 'png',
    'width' => 1,
    'height' => 1,
];

$expected = [
    // Article 1: draft-content, then a publish without a body (older SeoMatch versions).
    ['ArticleCreated', $created],
    ['CultureChanged', ['articleId' => 'e2e-1', 'culture' => 'pl-pl']],
    ['TitleChanged', ['articleId' => 'e2e-1', 'title' => SeoMatchCalls::TITLE_TEXT]],
    ['DescriptionChanged', ['articleId' => 'e2e-1', 'description' => SeoMatchCalls::DESCRIPTION_TEXT]],
    ['DraftContentChanged', ['articleId' => 'e2e-1', 'html' => SeoMatchCalls::CONTENT_HTML, 'userId' => SeoMatchCalls::USER_ID]],
    ['FlagsChanged', ['articleId' => 'e2e-1', 'flags' => ['Ai']]],
    ['ImageAdded', ['articleId' => 'e2e-1'] + $cover],
    ['ArticlePublished', ['articleId' => 'e2e-1', 'html' => null]],
    ['StatusChanged', ['articleId' => 'e2e-1', 'status' => 'Show']],
    ['PublishedDateChanged', ['articleId' => 'e2e-1', 'date' => '2026-12-07T09:30:00.123456+00:00']],
    ['TitleChanged', ['articleId' => 'e2e-1', 'title' => SeoMatchCalls::TITLE_TEXT]],
    ['StatusChanged', ['articleId' => 'e2e-1', 'status' => 'Show']],
    // Article 2: sent again by a current SeoMatch version, content in the publish body, status last.
    ['ArticleCreated', $created],
    ['TitleChanged', ['articleId' => 'e2e-2', 'title' => SeoMatchCalls::TITLE_TEXT]],
    ['DescriptionChanged', ['articleId' => 'e2e-2', 'description' => SeoMatchCalls::DESCRIPTION_TEXT]],
    ['ArticlePublished', ['articleId' => 'e2e-2', 'html' => SeoMatchCalls::PUBLISHED_HTML]],
    ['ImageAdded', ['articleId' => 'e2e-2'] + $cover],
    ['StatusChanged', ['articleId' => 'e2e-2', 'status' => 'Show']],
];

$failures = [];
foreach ($expected as $index => [$name, $fields]) {
    $event = $actual[$index] ?? null;
    if (!is_array($event) || ($event['event'] ?? null) !== $name) {
        $failures[] = sprintf('event %d: expected %s, got %s', $index + 1, $name, json_encode($event));
        continue;
    }
    foreach ($fields as $field => $value) {
        if (!array_key_exists($field, $event) || $event[$field] !== $value) {
            $failures[] = sprintf('event %d %s.%s: expected %s, got %s', $index + 1, $name, $field, json_encode($value), json_encode($event[$field] ?? null));
        }
    }
    echo "ok  event {$name}\n";
}
if (count($actual) !== count($expected)) {
    $failures[] = sprintf('expected %d events, got %d', count($expected), count($actual));
}

if ($failures !== []) {
    fwrite(STDERR, "FAIL:\n" . implode("\n", $failures) . "\n");
    exit(1);
}
