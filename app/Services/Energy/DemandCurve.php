<?php

namespace App\Services\Energy;

use App\Models\SupplyPoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Lo que el cliente compra a la red, y lo que ya vierte, hora a hora en los doce meses que acaban en el último día importado. */
class DemandCurve
{
    /** Uno de cada diez días, como mucho, se completa con la media de su mes. */
    public const MAX_FILLED_DAYS = 36;

    /**
     * Si hay curva suficiente para un estudio, y si no, por qué. No lee las horas.
     *
     * @return array{blocker: ?string, extension: bool, from: ?string, to: ?string, days: int, missing_days: int, fingerprint: ?string}
     */
    public function status(SupplyPoint $point): array
    {
        $to = DB::table('supply_point_days')->where('supply_point_id', $point->id)->max('day');
        if ($to === null) {
            return ['blocker' => 'no_curve', 'extension' => (bool) $point->has_self_consumption, 'from' => null, 'to' => null, 'days' => 0, 'missing_days' => 0, 'fingerprint' => null];
        }
        $end = CarbonImmutable::parse($to);
        $start = $end->subYearNoOverflow()->addDay();
        $blocks = DB::table('supply_point_days')->where('supply_point_id', $point->id)
            ->whereDate('day', '>=', $start->toDateString())->groupBy('import_id')->orderBy('import_id')
            ->selectRaw('import_id, count(*) as days, min(day) as first_day, max(day) as last_day')->get();
        $days = (int) $blocks->sum('days');
        $missing = (int) $start->diffInDays($end) + 1 - $days;
        // Si ya hay placas, el estudio es una ampliación y hacen falta los excedentes de cada día.
        $extension = $point->has_self_consumption || DB::table('supply_point_imports')->whereIn('id', $blocks->pluck('import_id'))
            ->where(fn ($query) => $query->where('export_kwh', '>', 0)->orWhere('self_consumption_kwh', '>', 0)->orWhere('generation_kwh', '>', 0))->exists();

        return [
            'blocker' => match (true) {
                $missing > self::MAX_FILLED_DAYS => 'missing_days',
                $extension && $this->lacksExports($point, $start->toDateString()) => 'no_exports',
                default => null,
            },
            'extension' => (bool) $extension,
            'from' => $start->toDateString(), 'to' => $end->toDateString(), 'days' => $days, 'missing_days' => $missing,
            'fingerprint' => hash('sha256', json_encode([
                $blocks->map(fn ($block) => [(int) $block->import_id, (int) $block->days, substr($block->first_day, 0, 10), substr($block->last_day, 0, 10)])->all(),
                $point->access_tariff, $point->has_self_consumption,
            ])),
        ];
    }

    /**
     * Una entrada por hora real, con su compra, sus excedentes, su mes, su periodo y su instante UTC.
     *
     * @return array{hours: list<array{kwh: float, export: float, month: int, period: ?string, utc: int}>, estimated_hours: int, filled_days: int}|null null si un mes no tiene ningún día con el que completar los que faltan
     */
    public function hours(SupplyPoint $point, string $from, string $to, string $zone): ?array
    {
        $timezone = TariffSchedule::timezone($zone);
        $rows = DB::table('supply_point_days')->where('supply_point_id', $point->id)
            ->whereDate('day', '>=', $from)->whereDate('day', '<=', $to)->get(['day', 'grid_kwh', 'export_kwh', 'estimated_hours'])
            ->mapWithKeys(fn ($row) => [substr($row->day, 0, 10) => $row]);
        $calendar = [];
        $sums = [];
        for ($day = CarbonImmutable::parse($from, $timezone); $day->toDateString() <= $to; $day = $day->addDay()) {
            $date = $day->toDateString();
            $slots = [];
            for ($instant = $day->getTimestamp(); $instant < $day->addDay()->getTimestamp(); $instant += 3600) {
                $slots[] = CarbonImmutable::createFromTimestamp($instant, $timezone);
            }
            $values = null;
            if (isset($rows[$date])) {
                $exports = json_decode($rows[$date]->export_kwh ?? '[]', true);
                foreach (json_decode($rows[$date]->grid_kwh, true) as $index => $kwh) {
                    $values[] = [(float) $kwh, (float) ($exports[$index] ?? 0)];
                }
            }
            $calendar[$date] = [$slots, $values];
            foreach ($values ?? [] as $index => $pair) {
                foreach ([$this->group($day), (string) $day->month] as $group) {
                    $sums[$group][$slots[$index]->hour][] = $pair;
                }
            }
        }

        $hours = [];
        $filled = 0;
        foreach ($calendar as [$slots, $values]) {
            $filled += $values === null ? 1 : 0;
            foreach ($slots as $index => $slot) {
                if ($values === null) {
                    $similar = $sums[$this->group($slot)][$slot->hour] ?? $sums[(string) $slot->month][$slot->hour] ?? null;
                    if ($similar === null) {
                        return null;
                    }
                }
                [$kwh, $export] = $values === null
                    ? [array_sum(array_column($similar, 0)) / count($similar), array_sum(array_column($similar, 1)) / count($similar)]
                    : $values[$index];
                $hours[] = [
                    'kwh' => $kwh,
                    'export' => $export,
                    'month' => $slot->month,
                    'period' => $point->access_tariff ? TariffSchedule::period($slot, $point->access_tariff, $zone) : null,
                    'utc' => $slot->getTimestamp(),
                ];
            }
        }

        return ['hours' => $hours, 'estimated_hours' => (int) $rows->sum('estimated_hours'), 'filled_days' => $filled];
    }

    private function lacksExports(SupplyPoint $point, string $from): bool
    {
        return DB::table('supply_point_days')->where('supply_point_id', $point->id)->whereDate('day', '>=', $from)->whereNull('export_kwh')->exists();
    }

    private function group(CarbonImmutable $day): string
    {
        return $day->month.($day->isWeekend() ? 'w' : 'l');
    }
}
