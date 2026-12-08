import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { cn } from '@/lib/utils';
import { index } from '@/routes/usage';

type Totals = {
    calls: number;
    inputTokens: number;
    outputTokens: number;
    totalTokens: number;
};

type MonthUsage = Totals & { month: string };
type StepUsage = Totals & { step: string };
type ProviderUsage = Totals & { provider: string; model: string | null };

const tokens = (count: number) => count.toLocaleString();

const monthLabel = (month: string) =>
    new Date(`${month}-01T00:00:00`).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'long',
    });

function TotalsTable<T extends Totals>({
    title,
    rows,
    label,
    rowKey,
    testId,
}: {
    title: string;
    rows: T[];
    label: (row: T) => string;
    rowKey: (row: T) => string;
    testId: string;
}) {
    return (
        <section className="space-y-2">
            <h3 className="text-sm font-medium">{title}</h3>
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No AI calls in this month.
                </p>
            ) : (
                <table className="w-full text-sm" data-test={testId}>
                    <thead className="text-left text-xs text-muted-foreground">
                        <tr>
                            <th className="py-1 font-normal" />
                            <th className="py-1 text-right font-normal">
                                Calls
                            </th>
                            <th className="py-1 text-right font-normal">
                                Input
                            </th>
                            <th className="py-1 text-right font-normal">
                                Output
                            </th>
                            <th className="py-1 text-right font-normal">
                                Total tokens
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row) => (
                            <tr key={rowKey(row)}>
                                <td className="py-1.5">{label(row)}</td>
                                <td className="py-1.5 text-right tabular-nums">
                                    {row.calls}
                                </td>
                                <td className="py-1.5 text-right tabular-nums">
                                    {tokens(row.inputTokens)}
                                </td>
                                <td className="py-1.5 text-right tabular-nums">
                                    {tokens(row.outputTokens)}
                                </td>
                                <td className="py-1.5 text-right font-medium tabular-nums">
                                    {tokens(row.totalTokens)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}

export default function Usage({
    month,
    months,
    steps,
    providers,
}: {
    month: string;
    months: MonthUsage[];
    steps: StepUsage[];
    providers: ProviderUsage[];
}) {
    return (
        <>
            <Head title="Usage" />

            <h1 className="sr-only">Usage</h1>

            <div className="space-y-8">
                <Heading
                    variant="small"
                    title="Usage"
                    description="AI tokens this Workspace's Processing consumed, as reported by each provider."
                />

                <section className="space-y-2">
                    <h3 className="text-sm font-medium">By month</h3>
                    {months.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No AI calls yet.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-md border text-sm">
                            {months.map((row) => (
                                <li key={row.month}>
                                    <Link
                                        href={index({
                                            query: { month: row.month },
                                        })}
                                        preserveScroll
                                        className={cn(
                                            'flex justify-between px-3 py-2 hover:bg-muted',
                                            { 'bg-muted': row.month === month },
                                        )}
                                    >
                                        <span>{monthLabel(row.month)}</span>
                                        <span className="tabular-nums">
                                            {tokens(row.totalTokens)} tokens
                                            {' · '}
                                            {row.calls} calls
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <h2 className="text-base font-medium">{monthLabel(month)}</h2>

                <TotalsTable
                    title="By Processing step"
                    rows={steps}
                    label={(row) => row.step}
                    rowKey={(row) => row.step}
                    testId="usage-steps"
                />

                <TotalsTable
                    title="By provider"
                    rows={providers}
                    label={(row) =>
                        row.model
                            ? `${row.provider} · ${row.model}`
                            : row.provider
                    }
                    rowKey={(row) => `${row.provider}-${row.model ?? ''}`}
                    testId="usage-providers"
                />
            </div>
        </>
    );
}
