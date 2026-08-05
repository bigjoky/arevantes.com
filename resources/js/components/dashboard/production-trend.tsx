import {
    Area,
    AreaChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

export type ProductionData = {
    points: Array<{
        date: string;
        energy_kwh: number;
    }>;
    has_data: boolean;
    total_kwh: number;
    daily_average_kwh: number;
    change_percent: number | null;
    best_day: string | null;
    best_day_kwh: number;
};

export default function ProductionTrend({
    production,
}: {
    production: ProductionData;
}) {
    const data = production.points.map((point) => ({
        ...point,
        label: formatDay(point.date),
    }));

    return (
        <Card className="gap-0 overflow-hidden py-0 shadow-none">
            <CardHeader className="border-b py-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <CardTitle className="text-base">
                            Producción de la flota
                        </CardTitle>
                        <CardDescription className="mt-1">
                            Energía diaria acumulada durante los últimos siete
                            días.
                        </CardDescription>
                    </div>
                    {production.change_percent !== null && (
                        <Badge
                            variant="outline"
                            className={
                                production.change_percent >= 0
                                    ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
                                    : 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400'
                            }
                        >
                            {formatChange(production.change_percent)} frente a
                            la semana anterior
                        </Badge>
                    )}
                </div>
            </CardHeader>
            <CardContent className="grid p-0 xl:grid-cols-[minmax(0,1fr)_18rem]">
                <div className="min-h-80 p-4 md:p-5">
                    {production.has_data ? (
                        <div
                            className="h-72 w-full"
                            role="img"
                            aria-label="Gráfico de energía diaria producida durante los últimos siete días"
                        >
                            <ResponsiveContainer width="100%" height="100%">
                                <AreaChart
                                    data={data}
                                    margin={{
                                        top: 12,
                                        right: 12,
                                        bottom: 0,
                                        left: 0,
                                    }}
                                >
                                    <defs>
                                        <linearGradient
                                            id="dashboardProduction"
                                            x1="0"
                                            y1="0"
                                            x2="0"
                                            y2="1"
                                        >
                                            <stop
                                                offset="5%"
                                                stopColor="var(--chart-2)"
                                                stopOpacity={0.35}
                                            />
                                            <stop
                                                offset="95%"
                                                stopColor="var(--chart-2)"
                                                stopOpacity={0.02}
                                            />
                                        </linearGradient>
                                    </defs>
                                    <CartesianGrid
                                        strokeDasharray="3 3"
                                        vertical={false}
                                        stroke="var(--border)"
                                    />
                                    <XAxis
                                        dataKey="label"
                                        axisLine={false}
                                        tickLine={false}
                                        tick={{ fontSize: 11 }}
                                    />
                                    <YAxis
                                        axisLine={false}
                                        tickLine={false}
                                        tick={{ fontSize: 11 }}
                                        width={44}
                                        tickFormatter={(value) =>
                                            formatCompact(Number(value))
                                        }
                                    />
                                    <Tooltip
                                        cursor={{
                                            stroke: 'var(--border)',
                                            strokeDasharray: '3 3',
                                        }}
                                        formatter={(value) => [
                                            `${formatEnergy(Number(value))} kWh`,
                                            'Energía',
                                        ]}
                                        labelFormatter={(_, payload) =>
                                            payload[0]
                                                ? formatFullDate(
                                                      String(
                                                          payload[0].payload
                                                              .date,
                                                      ),
                                                  )
                                                : ''
                                        }
                                        contentStyle={{
                                            borderRadius: '0.5rem',
                                            borderColor: 'var(--border)',
                                            background: 'var(--popover)',
                                            color: 'var(--popover-foreground)',
                                        }}
                                    />
                                    <Area
                                        type="monotone"
                                        dataKey="energy_kwh"
                                        stroke="var(--chart-2)"
                                        strokeWidth={2.5}
                                        fill="url(#dashboardProduction)"
                                        activeDot={{ r: 4 }}
                                    />
                                </AreaChart>
                            </ResponsiveContainer>
                        </div>
                    ) : (
                        <div className="flex h-72 flex-col items-center justify-center text-center">
                            <span className="mb-3 size-7 rounded-full border-4 border-amber-400/70 bg-amber-400/10" />
                            <p className="text-sm font-medium">
                                Aún no hay histórico suficiente
                            </p>
                            <p className="mt-1 max-w-sm text-xs text-muted-foreground">
                                La tendencia aparecerá cuando se registren
                                lecturas de monitorización.
                            </p>
                        </div>
                    )}
                </div>
                <aside className="grid border-t bg-muted/20 sm:grid-cols-3 xl:grid-cols-1 xl:border-t-0 xl:border-l">
                    <ProductionMetric
                        label="Producción semanal"
                        value={`${formatEnergy(production.total_kwh)} kWh`}
                        detail="Últimos siete días"
                    />
                    <ProductionMetric
                        label="Media diaria"
                        value={`${formatEnergy(production.daily_average_kwh)} kWh`}
                        detail="Incluye días sin producción"
                    />
                    <ProductionMetric
                        label="Mejor día"
                        value={
                            production.best_day
                                ? `${formatEnergy(production.best_day_kwh)} kWh`
                                : '—'
                        }
                        detail={
                            production.best_day
                                ? formatFullDate(production.best_day)
                                : 'Sin datos'
                        }
                    />
                </aside>
            </CardContent>
        </Card>
    );
}

function ProductionMetric({
    label,
    value,
    detail,
}: {
    label: string;
    value: string;
    detail: string;
}) {
    return (
        <div className="border-b p-5 last:border-b-0 sm:border-r sm:border-b-0 sm:last:border-r-0 xl:border-r-0 xl:border-b xl:last:border-b-0">
            <div className="text-xs text-muted-foreground">{label}</div>
            <div className="mt-2 text-xl font-semibold tracking-tight tabular-nums">
                {value}
            </div>
            <p className="mt-1 text-xs text-muted-foreground">{detail}</p>
        </div>
    );
}

function formatEnergy(value: number) {
    return new Intl.NumberFormat('es-ES', {
        maximumFractionDigits: 1,
    }).format(value);
}

function formatCompact(value: number) {
    return new Intl.NumberFormat('es-ES', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(value);
}

function formatDay(value: string) {
    return new Intl.DateTimeFormat('es-ES', {
        weekday: 'short',
    }).format(new Date(`${value}T00:00:00`));
}

function formatFullDate(value: string) {
    return new Intl.DateTimeFormat('es-ES', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
    }).format(new Date(`${value}T00:00:00`));
}

function formatChange(value: number) {
    const formatted = new Intl.NumberFormat('es-ES', {
        maximumFractionDigits: 1,
        signDisplay: 'always',
    }).format(value);

    return `${formatted}%`;
}
