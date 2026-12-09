<?php

use App\Search\Domain\RankFusion;

test('a Bookmark ranked well by both meaning and words comes before one ranked by only one', function () {
    $semantic = ['talk', 'essay', 'paper'];
    $fullText = ['paper', 'talk'];

    expect(array_keys(RankFusion::fuse([$semantic, $fullText])))->toBe(['talk', 'paper', 'essay']);
});

test('scores are reciprocal ranks summed over the rankings (k = 60)', function () {
    $scores = RankFusion::fuse([['a', 'b'], ['b']]);

    expect($scores['a'])->toEqualWithDelta(1 / 61, 1e-12)
        ->and($scores['b'])->toEqualWithDelta(1 / 62 + 1 / 61, 1e-12);
});

test('a smaller k rewards the top ranks more', function () {
    expect(RankFusion::fuse([['a', 'b']], k: 1))->toEqualWithDelta(['a' => 1 / 2, 'b' => 1 / 3], 1e-12);
});

test('an id repeated in one ranking counts once, at its best rank', function () {
    expect(RankFusion::fuse([['a', 'b', 'a']]))->toEqualWithDelta(['a' => 1 / 61, 'b' => 1 / 62], 1e-12);
});

test('ties keep the order in which the ids were first ranked', function () {
    expect(array_keys(RankFusion::fuse([['x', 'y'], ['y', 'x']])))->toBe(['x', 'y'])
        ->and(array_keys(RankFusion::fuse([['y'], ['x']])))->toBe(['y', 'x']);
});

test('no rankings fuse into nothing', function () {
    expect(RankFusion::fuse([]))->toBe([])
        ->and(RankFusion::fuse([[], []]))->toBe([]);
});
