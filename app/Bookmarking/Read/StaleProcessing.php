<?php

namespace App\Bookmarking\Read;

use App\Bookmarking\Domain\ProcessingStep;
use DateTimeInterface;
use Illuminate\Database\ConnectionInterface;

/**
 * Read side (ADR-0005): Bookmarks left in a Processing step, unchanged since
 * a given time, in every Workspace (their step job was lost, e.g. with a
 * worker that died).
 */
final readonly class StaleProcessing
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return list<array{bookmarkId: string, step: ProcessingStep}>
     */
    public function unchangedSince(DateTimeInterface $since): array
    {
        $states = array_map(fn (ProcessingStep $step) => $step->state()->value, ProcessingStep::cases());

        /** @var list<object{id: string, processing_state: string}> $rows */
        $rows = $this->db->table('bookmarks')
            ->whereIn('processing_state', $states)
            ->where('updated_at', '<', $since)
            ->orderBy('updated_at')
            ->get(['id', 'processing_state'])
            ->all();

        return array_map(fn (object $row) => ['bookmarkId' => $row->id, 'step' => self::stepIn($row->processing_state)], $rows);
    }

    private static function stepIn(string $state): ProcessingStep
    {
        foreach (ProcessingStep::cases() as $step) {
            if ($step->state()->value === $state) {
                return $step;
            }
        }

        throw new \LogicException("No Processing step has the state [{$state}].");
    }
}
