<?php

use App\Search\Domain\Chunking;

test('Content that fits one Chunk is one Chunk', function () {
    expect((new Chunking(maxTokens: 500))->split("  A short article.\n\nWith two paragraphs.  "))
        ->toBe(["A short article.\n\nWith two paragraphs."]);
});

test('blank Content has no Chunks', function () {
    expect((new Chunking(maxTokens: 500))->split(" \n\n \t"))->toBe([]);
});

test('paragraphs are packed into Chunks of about the token limit without being cut', function () {
    // ~4 characters per token: a 10-token Chunk holds about 40 characters.
    $content = "First paragraph here.\n\nSecond one.\n\nThird paragraph, a bit longer.";

    expect((new Chunking(maxTokens: 10))->split($content))->toBe([
        "First paragraph here.\n\nSecond one.",
        'Third paragraph, a bit longer.',
    ]);
});

test('a paragraph longer than a Chunk is cut between sentences', function () {
    $content = 'One sentence here. Another sentence there. A third one! And a fourth?';

    expect((new Chunking(maxTokens: 12))->split($content))->toBe([
        'One sentence here. Another sentence there.',
        'A third one! And a fourth?',
    ]);
});

test('a sentence longer than a Chunk is cut between words', function () {
    expect((new Chunking(maxTokens: 3))->split('alpha beta gamma delta epsilon'))
        ->toBe(['alpha beta', 'gamma delta', 'epsilon']);
});

test('a word longer than a Chunk is cut inside it', function () {
    expect((new Chunking(maxTokens: 2))->split('abcdefghijkl'))->toBe(['abcdefgh', 'ijkl']);
});

test('no Chunk is over the limit, they keep the order and nothing is lost', function () {
    $content = implode("\n\n", array_map(
        fn (int $i) => str_repeat("Sentence {$i} of the transcript. ", $i % 9 + 1),
        range(1, 200),
    ));

    $chunks = (new Chunking(maxTokens: 500))->split($content);

    expect(count($chunks))->toBeGreaterThan(5)
        ->and(array_filter($chunks, fn (string $chunk) => mb_strlen($chunk) > 2000))->toBe([])
        ->and(preg_replace('/\s+/', '', implode('', $chunks)))->toBe(preg_replace('/\s+/', '', $content));
});
