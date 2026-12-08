<?php

namespace App\Search\Domain;

/**
 * Reciprocal-rank fusion (ADR-0008): merges rankings of the same ids (e.g.
 * by vector similarity and by full-text relevance) into one, without
 * comparing their incomparable scores. An id scores the sum of
 * 1 / (k + rank) over the rankings it appears in (rank from 1).
 */
final class RankFusion
{
    /**
     * @param  list<list<string>>  $rankings  ids, best first
     * @return array<string, float> fused scores, best first; ties keep the order in which ids were first ranked
     */
    public static function fuse(array $rankings, int $k = 60): array
    {
        $scores = [];

        foreach ($rankings as $ranking) {
            $seen = [];

            foreach ($ranking as $index => $id) {
                if (isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $scores[$id] = ($scores[$id] ?? 0.0) + 1 / ($k + $index + 1);
            }
        }

        // uasort is stable, so equal scores keep their first-ranked order.
        uasort($scores, fn (float $a, float $b) => $b <=> $a);

        return $scores;
    }
}
