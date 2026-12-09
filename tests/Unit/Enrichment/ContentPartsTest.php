<?php

use App\Enrichment\Domain\ContentParts;

test('paragraphs are packed into parts without being cut', function () {
    $content = "First paragraph here.\n\nSecond one.\n\nThird paragraph, a bit longer.";

    expect(ContentParts::split($content, 40))->toBe([
        "First paragraph here.\n\nSecond one.",
        'Third paragraph, a bit longer.',
    ]);
});

test('content that fits is one part', function () {
    expect(ContentParts::split("  Short.\n\nAlso short.  ", 100))->toBe(["Short.\n\nAlso short."]);
});

test('a paragraph longer than a part is cut between sentences', function () {
    $content = 'One sentence here. Another sentence there. A third one! And a fourth?';

    expect(ContentParts::split($content, 45))->toBe([
        'One sentence here. Another sentence there.',
        'A third one! And a fourth?',
    ]);
});

test('a sentence longer than a part is cut inside it', function () {
    expect(ContentParts::split('abcdefghijkl', 5))->toBe(['abcde', 'fghij', 'kl']);
});

test('no part is longer than the limit and nothing is lost', function () {
    $content = implode("\n\n", array_map(
        fn (int $i) => str_repeat("Sentence {$i} of the text. ", $i % 7 + 1),
        range(1, 40),
    ));

    $parts = ContentParts::split($content, 120);

    expect(array_filter($parts, fn (string $part) => mb_strlen($part) > 120))->toBe([])
        ->and(preg_replace('/\s+/', '', implode('', $parts)))->toBe(preg_replace('/\s+/', '', $content));
});
