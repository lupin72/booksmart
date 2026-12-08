<?php

namespace App\Enrichment\Read;

use App\Identity\Domain\WorkspaceId;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Read side: a Workspace's Usage, summed per month and, within a month,
 * per Processing step and per provider and model. Months are calendar
 * months in the application's timezone.
 */
final readonly class UsageTotals
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * The most recent months with Usage, newest first.
     *
     * @return list<UsageTotal>
     */
    public function perMonth(WorkspaceId $workspaceId, int $months = 12): array
    {
        $timezone = config()->string('app.timezone');

        return $this->totals(
            $this->records($workspaceId)
                ->selectRaw("to_char(recorded_at at time zone ?, 'YYYY-MM') as month", [$timezone])
                ->groupBy('month')
                ->orderByDesc('month')
                ->limit($months),
            fn (object $row) => ['month' => $this->string($row, 'month')],
        );
    }

    /**
     * @return list<UsageTotal>
     */
    public function perStep(WorkspaceId $workspaceId, CarbonImmutable $month): array
    {
        return $this->totals(
            $this->inMonth($workspaceId, $month)->addSelect('step')->groupBy('step')->orderBy('step'),
            fn (object $row) => ['step' => $this->string($row, 'step')],
        );
    }

    /**
     * @return list<UsageTotal>
     */
    public function perProvider(WorkspaceId $workspaceId, CarbonImmutable $month): array
    {
        return $this->totals(
            $this->inMonth($workspaceId, $month)->addSelect('provider', 'model')->groupBy('provider', 'model')->orderBy('provider')->orderBy('model'),
            fn (object $row) => ['provider' => $this->string($row, 'provider'), 'model' => property_exists($row, 'model') && is_string($row->model) ? $row->model : null],
        );
    }

    private function records(WorkspaceId $workspaceId): Builder
    {
        return $this->db->table('usage_records')
            ->where('workspace_id', $workspaceId->value)
            ->selectRaw('count(*) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens');
    }

    private function inMonth(WorkspaceId $workspaceId, CarbonImmutable $month): Builder
    {
        return $this->records($workspaceId)
            ->where('recorded_at', '>=', $month->startOfMonth())
            ->where('recorded_at', '<', $month->startOfMonth()->addMonth());
    }

    /**
     * @param  callable(object): array{month?: string, step?: string, provider?: string, model?: string|null}  $group
     * @return list<UsageTotal>
     */
    private function totals(Builder $query, callable $group): array
    {
        $totals = [];

        foreach ($query->get() as $row) {
            /** @var object{calls: int|string, input_tokens: int|string, output_tokens: int|string} $row */
            $totals[] = new UsageTotal(...[
                'calls' => (int) $row->calls,
                'inputTokens' => (int) $row->input_tokens,
                'outputTokens' => (int) $row->output_tokens,
                ...$group($row),
            ]);
        }

        return $totals;
    }

    private function string(object $row, string $column): string
    {
        $value = property_exists($row, $column) ? $row->{$column} : null;

        return is_string($value) ? $value : '';
    }
}
