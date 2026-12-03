import { Table2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useId, useState, useSyncExternalStore } from 'react';
import {
    Bar,
    BarChart,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Button } from '@/components/ui/button';

/** A chart value: number only for geometry, string for every visible text. */
export type ChartPoint = { value: number; formatted: string };

export type ChartMonth = { key: string; label: string; long_label: string };

export type ChartSeries = {
    key: string;
    label: string;
    values: ChartPoint[];
};

/** Flat color token per series (same in bars and legend). */
const SERIES_COLOR: Record<string, string> = {
    necessary: 'var(--role-chart-necessary)',
    want: 'var(--role-chart-want)',
    unforeseen: 'var(--role-chart-unforeseen)',
    unclassified: 'var(--role-chart-unclassified)',
    income: 'var(--role-success-fg)',
};

function seriesColor(key: string): string {
    return SERIES_COLOR[key] ?? SERIES_COLOR.unclassified;
}

const reducedMotionQuery =
    typeof window === 'undefined'
        ? undefined
        : window.matchMedia('(prefers-reduced-motion: reduce)');

/** True when the user asks for reduced motion (chart animations off). */
function usePrefersReducedMotion(): boolean {
    return useSyncExternalStore(
        (callback) => {
            reducedMotionQuery?.addEventListener('change', callback);

            return () =>
                reducedMotionQuery?.removeEventListener('change', callback);
        },
        () => reducedMotionQuery?.matches ?? false,
        () => true,
    );
}

/** Legend with the same flat colors as the bars. */
function Legend({ series }: { series: ChartSeries[] }) {
    return (
        <ul
            className="flex flex-wrap gap-x-4 gap-y-1 text-sm"
            aria-hidden="true"
        >
            {series.map((item) => (
                <li key={item.key} className="flex items-center gap-2">
                    <span
                        className="size-3.5 shrink-0 rounded-sm"
                        style={{ backgroundColor: seriesColor(item.key) }}
                    />
                    {item.label}
                </li>
            ))}
        </ul>
    );
}

type Row = Record<string, string | number>;

/** Tooltip showing only the server formatted strings. */
function ChartTooltip({
    active,
    payload,
    series,
}: {
    active?: boolean;
    payload?: { payload: Row }[];
    series: ChartSeries[];
}) {
    const row = payload?.[0]?.payload;

    if (!active || !row) {
        return null;
    }

    return (
        <div className="rounded-md border border-border bg-popover px-3 py-2 text-sm text-popover-foreground shadow-md">
            <p className="font-semibold">{row.long_label}</p>
            {series.map((item) => (
                <p
                    key={item.key}
                    className="flex justify-between gap-4 tabular-nums"
                >
                    <span>{item.label}</span>
                    <span>{row[`${item.key}_formatted`]}</span>
                </p>
            ))}
            {series.length > 1 && (
                <p className="mt-1 flex justify-between gap-4 border-t border-border pt-1 font-semibold tabular-nums">
                    <span>Total</span>
                    <span>{row.total_formatted}</span>
                </p>
            )}
        </div>
    );
}

/** X axis tick: month label and its total, both server strings. */
function MonthTick({
    x,
    y,
    payload,
    rows,
}: {
    x?: number;
    y?: number;
    payload?: { index: number };
    rows: Row[];
}) {
    const row = payload ? rows[payload.index] : undefined;

    if (!row || x === undefined || y === undefined) {
        return null;
    }

    return (
        <g transform={`translate(${x},${y})`}>
            <text
                dy={14}
                textAnchor="middle"
                style={{ fill: 'var(--muted-foreground)', fontSize: 12 }}
            >
                {row.label}
            </text>
            <text
                dy={30}
                textAnchor="middle"
                style={{
                    fill: 'var(--foreground)',
                    fontSize: 12,
                    fontWeight: 600,
                }}
            >
                {row.total_formatted}
            </text>
        </g>
    );
}

/**
 * Bar chart (stacked when there are several series) with an equivalent data
 * table. The chart is one image with an accessible name and description;
 * the table carries the same values for assistive technology.
 */
export function MonthlyBarChart({
    title,
    description,
    months,
    series,
    totals,
}: {
    title: string;
    description: string;
    months: ChartMonth[];
    series: ChartSeries[];
    totals: ChartPoint[];
}) {
    const id = useId().replace(/:/g, '');
    const reducedMotion = usePrefersReducedMotion();
    const [showTable, setShowTable] = useState(false);

    const rows: Row[] = months.map((month, index) => {
        const row: Row = {
            label: month.label,
            long_label: month.long_label,
            total_formatted: totals[index].formatted,
        };

        for (const item of series) {
            row[item.key] = item.values[index].value;
            row[`${item.key}_formatted`] = item.values[index].formatted;
        }

        return row;
    });

    return (
        <figure
            className="grid gap-3"
            aria-labelledby={`${id}-title`}
            aria-describedby={`${id}-desc`}
        >
            <figcaption className="sr-only">
                <span id={`${id}-title`}>{title}</span>
                <span id={`${id}-desc`}>{description}</span>
            </figcaption>

            {series.length > 1 && <Legend series={series} />}

            <div
                role="img"
                aria-labelledby={`${id}-title`}
                aria-describedby={`${id}-desc`}
                className="h-56 w-full"
            >
                <ResponsiveContainer width="100%" height="100%">
                    <BarChart
                        data={rows}
                        margin={{ top: 8, right: 8, bottom: 8, left: 8 }}
                        accessibilityLayer={false}
                    >
                        <XAxis
                            dataKey="label"
                            interval={0}
                            height={40}
                            tickLine={false}
                            axisLine={{ stroke: 'var(--border)' }}
                            tick={<MonthTick rows={rows} />}
                        />
                        {/* Numeric ticks would need client formatting: hidden. */}
                        <YAxis hide />
                        <Tooltip
                            cursor={{ fill: 'var(--muted)' }}
                            isAnimationActive={!reducedMotion}
                            content={<ChartTooltip series={series} />}
                        />
                        {series.map((item) => (
                            <Bar
                                key={item.key}
                                dataKey={item.key}
                                name={item.label}
                                stackId="total"
                                fill={seriesColor(item.key)}
                                // Separation border in the card surface color.
                                stroke="var(--card)"
                                strokeWidth={1}
                                maxBarSize={56}
                                isAnimationActive={!reducedMotion}
                            />
                        ))}
                    </BarChart>
                </ResponsiveContainer>
            </div>

            <div>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    aria-expanded={showTable}
                    aria-controls={`${id}-table`}
                    onClick={() => setShowTable((value) => !value)}
                >
                    <Table2 aria-hidden="true" />
                    {showTable
                        ? 'Ocultar tabla de datos'
                        : 'Ver tabla de datos'}
                </Button>
            </div>

            <div
                id={`${id}-table`}
                hidden={!showTable}
                className="overflow-x-auto"
            >
                <table className="w-full text-sm">
                    <caption className="pb-2 text-left text-muted-foreground">
                        {title} (USD)
                    </caption>
                    <thead className="border-b border-border text-left text-muted-foreground">
                        <tr>
                            <th scope="col" className="py-2 pr-3 font-medium">
                                Mes
                            </th>
                            {series.length > 1 &&
                                series.map((item) => (
                                    <th
                                        key={item.key}
                                        scope="col"
                                        className="py-2 pr-3 text-right font-medium"
                                    >
                                        {item.label}
                                    </th>
                                ))}
                            <th
                                scope="col"
                                className="py-2 text-right font-medium"
                            >
                                Total
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={String(row.label)}
                                className="border-b border-border last:border-0"
                            >
                                <th
                                    scope="row"
                                    className="py-2 pr-3 text-left font-normal"
                                >
                                    {row.long_label}
                                </th>
                                {series.length > 1 &&
                                    series.map((item) => (
                                        <td
                                            key={item.key}
                                            className="py-2 pr-3 text-right tabular-nums"
                                        >
                                            {row[`${item.key}_formatted`]}
                                        </td>
                                    ))}
                                <td className="py-2 text-right font-semibold tabular-nums">
                                    {row.total_formatted}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </figure>
    );
}

/** A month of the investment chart: geometry number and server strings. */
export type InvestmentPoint = ChartMonth & ChartPoint;

/** Tooltip of the investment line: the month and its formatted total. */
function InvestmentTooltip({
    active,
    payload,
}: {
    active?: boolean;
    payload?: { payload: Row }[];
}) {
    const row = payload?.[0]?.payload;

    if (!active || !row) {
        return null;
    }

    return (
        <div className="rounded-md border border-border bg-popover px-3 py-2 text-sm text-popover-foreground shadow-md">
            <p className="font-semibold">{row.long_label}</p>
            <p className="tabular-nums">Total: {row.total_formatted}</p>
        </div>
    );
}

/**
 * Line with dots: total of the active investment accounts at the close of
 * each month (server values; the number is only geometry). Same pattern as
 * the bar charts: one image with name and description, a toggleable data
 * table, no animation with prefers-reduced-motion. Dots are large and have a
 * surface-colored border, so they read without relying on color.
 */
export function InvestmentLineChart({
    title,
    description,
    points,
}: {
    title: string;
    description: string;
    points: InvestmentPoint[];
}) {
    const id = useId().replace(/:/g, '');
    const reducedMotion = usePrefersReducedMotion();
    const [showTable, setShowTable] = useState(false);

    const rows: Row[] = points.map((point) => ({
        label: point.label,
        long_label: point.long_label,
        total: point.value,
        total_formatted: point.formatted,
    }));

    return (
        <figure
            className="grid gap-3"
            aria-labelledby={`${id}-title`}
            aria-describedby={`${id}-desc`}
        >
            <figcaption className="sr-only">
                <span id={`${id}-title`}>{title}</span>
                <span id={`${id}-desc`}>{description}</span>
            </figcaption>

            <div
                role="img"
                aria-labelledby={`${id}-title`}
                aria-describedby={`${id}-desc`}
                className="h-56 w-full"
            >
                <ResponsiveContainer width="100%" height="100%">
                    <LineChart
                        data={rows}
                        margin={{ top: 12, right: 24, bottom: 8, left: 24 }}
                        accessibilityLayer={false}
                    >
                        <XAxis
                            dataKey="label"
                            interval={0}
                            height={40}
                            tickLine={false}
                            axisLine={{ stroke: 'var(--border)' }}
                            tick={<MonthTick rows={rows} />}
                        />
                        {/* Numeric ticks would need client formatting: hidden. */}
                        <YAxis hide domain={['auto', 'auto']} />
                        <Tooltip
                            cursor={{ stroke: 'var(--border)' }}
                            isAnimationActive={!reducedMotion}
                            content={<InvestmentTooltip />}
                        />
                        <Line
                            type="linear"
                            dataKey="total"
                            name="Total"
                            stroke="var(--role-chart-investment)"
                            strokeWidth={2}
                            dot={{
                                r: 5,
                                fill: 'var(--role-chart-investment)',
                                stroke: 'var(--card)',
                                strokeWidth: 2,
                            }}
                            activeDot={{
                                r: 7,
                                fill: 'var(--role-chart-investment)',
                                stroke: 'var(--foreground)',
                                strokeWidth: 2,
                            }}
                            isAnimationActive={!reducedMotion}
                        />
                    </LineChart>
                </ResponsiveContainer>
            </div>

            <div>
                <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 md:min-h-9"
                    aria-expanded={showTable}
                    aria-controls={`${id}-table`}
                    onClick={() => setShowTable((value) => !value)}
                >
                    <Table2 aria-hidden="true" />
                    {showTable
                        ? 'Ocultar tabla de datos'
                        : 'Ver tabla de datos'}
                </Button>
            </div>

            <div
                id={`${id}-table`}
                hidden={!showTable}
                className="overflow-x-auto"
            >
                <table className="w-full text-sm">
                    <caption className="pb-2 text-left text-muted-foreground">
                        {title} (USD)
                    </caption>
                    <thead className="border-b border-border text-left text-muted-foreground">
                        <tr>
                            <th scope="col" className="py-2 pr-3 font-medium">
                                Mes
                            </th>
                            <th
                                scope="col"
                                className="py-2 text-right font-medium"
                            >
                                Total
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={String(row.label)}
                                className="border-b border-border last:border-0"
                            >
                                <th
                                    scope="row"
                                    className="py-2 pr-3 text-left font-normal"
                                >
                                    {row.long_label}
                                </th>
                                <td className="py-2 text-right font-semibold tabular-nums">
                                    {row.total_formatted}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </figure>
    );
}

/** Dashboard card with a heading. */
export function DashboardCard({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="grid content-start gap-4 rounded-xl border border-border bg-card p-4 md:p-5"
        >
            <h2 id={id} className="text-base font-semibold">
                {title}
            </h2>
            {children}
        </section>
    );
}
