<?php

namespace App\Services\Energy;

/**
 * En una ampliación, la demanda es lo que hoy se compra a la red y los excedentes de hoy se suman a los nuevos.
 * Cruza demanda y producción hora a hora, una vez por cada año de sol, y promedia.
 * Promediar antes el sol borraría los días nublados y daría más autoconsumo del real.
 */
class StudyCalculator
{
    /** Se guarda con cada estudio. Subirla si cambia el cálculo. */
    public const METHOD = 2;

    /**
     * @param  list<array{kwh: float, export: float, month: int, period: ?string, utc: int}>  $hours
     * @param  list<array<int, list<float>>>  $solar  W de 1 kWp por superficie, año y hora UTC
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     */
    public function calculate(array $hours, array $solar, array $inputs): array
    {
        $prices = array_map(fn (array $hour) => (float) ($inputs['price_mode'] === 'single' ? $inputs['prices']['single'] : $inputs['prices'][$hour['period']]), $hours);
        $demand = array_sum(array_column($hours, 'kwh'));
        $exported = array_sum(array_column($hours, 'export'));
        $currentCost = $this->simulate($hours, array_fill(0, count($hours), 0.0), $prices, (float) $inputs['surplus_price'], null)['cost'];
        $places = [];
        foreach ($hours as $hour) {
            $places[] = array_map('intval', explode(' ', gmdate('n j G', $hour['utc'])));
        }

        $factors = array_map(fn (array $surface) => $surface['kwp'] / 1000 * (1 - $inputs['loss_percent'] / 100), $inputs['surfaces']);
        $limit = $inputs['inverter_kw'] ?? INF;
        $battery = $inputs['battery'] ?? null;
        $runs = ['solar' => [], 'battery' => []];
        $productions = [];
        foreach (array_keys($solar[0]) as $year) {
            $start = gmmktime(0, 0, 0, 1, 1, $year);
            $leap = gmdate('L', $start) === '1';
            $production = [];
            foreach ($places as [$month, $day, $hour]) {
                $day = $month === 2 && $day === 29 && ! $leap ? 28 : $day;
                $slot = intdiv(gmmktime($hour, 0, 0, $month, $day, $year) - $start, 3600);
                $output = 0.0;
                foreach ($factors as $surface => $factor) {
                    $output += $solar[$surface][$year][$slot] * $factor;
                }
                $production[] = min($limit, $output);
            }
            $productions[$year] = array_sum($production);
            $runs['solar'][] = $this->simulate($hours, $production, $prices, (float) $inputs['surplus_price'], null);
            if ($battery) {
                $runs['battery'][] = $this->simulate($hours, $production, $prices, (float) $inputs['surplus_price'], $battery);
            }
        }

        $produced = array_sum($productions) / count($productions);
        $scenarios = [];
        foreach (array_filter($runs) as $name => $years) {
            $investment = $inputs['investment'] + ($name === 'battery' ? $battery['investment'] : 0);
            $scenarios[$name] = $this->scenario($years, $demand, $currentCost, $produced + $exported, (float) $investment, $inputs);
        }

        return [
            'demand_kwh' => round($demand, 1),
            'current_surplus_kwh' => round($exported, 1),
            'current_cost' => round($currentCost, 2),
            'production' => ['kwh' => round($produced, 1), 'min_kwh' => round(min($productions), 1), 'max_kwh' => round(max($productions), 1)],
            'weather_years' => array_keys($solar[0]),
            'scenarios' => $scenarios,
            'months' => $this->months($runs['solar']),
        ];
    }

    /**
     * La batería solo guarda excedentes y se descarga en cuanto hay demanda. No compra energía barata de la red.
     *
     * @param  list<array{kwh: float, export: float, month: int}>  $hours
     * @param  list<float>  $production
     * @param  list<float>  $prices
     * @param  array{usable_kwh: float, power_kw: float, efficiency_percent: float}|null  $battery
     * @return array{grid: float, surplus: float, cost: float, compensation: float, months: array<int, array<string, float>>}
     */
    private function simulate(array $hours, array $production, array $prices, float $surplusPrice, ?array $battery): array
    {
        $months = array_fill(1, 12, ['demand' => 0.0, 'production' => 0.0, 'grid' => 0.0, 'surplus' => 0.0, 'bill' => 0.0]);
        $stored = 0.0;
        $capacity = (float) ($battery['usable_kwh'] ?? 0);
        $power = (float) ($battery['power_kw'] ?? 0);
        $efficiency = (float) ($battery['efficiency_percent'] ?? 100) / 100;
        foreach ($hours as $index => $hour) {
            $balance = $production[$index] - $hour['kwh'];
            $surplus = $hour['export'] + max(0.0, $balance);
            $grid = max(0.0, -$balance);
            if ($battery) {
                $charge = min($surplus, $power, $capacity - $stored);
                $delivered = min($grid, $power, $stored * $efficiency);
                $stored += $charge - $delivered / $efficiency;
                $surplus -= $charge;
                $grid -= $delivered;
            }
            $month = &$months[$hour['month']];
            $month['demand'] += $hour['kwh'];
            $month['production'] += $production[$index];
            $month['grid'] += $grid;
            $month['surplus'] += $surplus;
            $month['bill'] += $grid * $prices[$index];
            unset($month);
        }
        $cost = $compensation = 0.0;
        foreach ($months as $month) {
            // La compensación simplificada no puede superar el término de energía del mes.
            $discount = min($month['bill'], $month['surplus'] * $surplusPrice);
            $compensation += $discount;
            $cost += $month['bill'] - $discount;
        }

        return ['grid' => array_sum(array_column($months, 'grid')), 'surplus' => array_sum(array_column($months, 'surplus')), 'cost' => $cost, 'compensation' => $compensation, 'months' => $months];
    }

    /**
     * @param  list<array<string, mixed>>  $years
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     */
    private function scenario(array $years, float $demand, float $currentCost, float $available, float $investment, array $inputs): array
    {
        $average = fn (string $key) => array_sum(array_column($years, $key)) / count($years);
        $savings = array_map(fn (array $year) => $currentCost - $year['cost'], $years);
        $saving = array_sum($savings) / count($savings);
        $surplus = $average('surplus');
        $used = $demand - $average('grid');

        return [
            'grid_kwh' => round($average('grid'), 1),
            'surplus_kwh' => round($surplus, 1),
            'used_kwh' => round($used, 1),
            // Parte de la producción nueva y de los excedentes de hoy que no se vierte, y parte de la demanda que no se compra.
            'self_consumption_percent' => $available > 0 ? round(($available - $surplus) / $available * 100, 1) : 0.0,
            'coverage_percent' => $demand > 0 ? round($used / $demand * 100, 1) : 0.0,
            'energy_cost' => round($average('cost'), 2),
            'compensation' => round($average('compensation'), 2),
            'savings' => round($saving, 2),
            'savings_min' => round(min($savings), 2),
            'savings_max' => round(max($savings), 2),
            'investment' => round($investment, 2),
            ...$this->payback($saving, $investment, $inputs),
        ];
    }

    /**
     * Precios constantes. El ahorro baja cada año lo mismo que la producción.
     *
     * @param  array<string, mixed>  $inputs
     * @return array{payback_years: ?float, net_benefit: float}
     */
    private function payback(float $saving, float $investment, array $inputs): array
    {
        $balance = -$investment;
        $payback = null;
        for ($year = 1; $year <= $inputs['horizon_years']; $year++) {
            $net = $saving * (1 - $inputs['degradation_percent'] / 100) ** ($year - 1) - $inputs['maintenance'];
            if ($balance < 0 && $balance + $net >= 0) {
                $payback = round($year - 1 - $balance / $net, 1);
            } elseif ($balance >= 0 && $balance + $net < 0) {
                $payback = null;
            }
            $balance += $net;
        }

        return ['payback_years' => $payback, 'net_benefit' => round($balance, 2)];
    }

    /**
     * @param  list<array{months: array<int, array<string, float>>}>  $years
     * @return list<array<string, float|int>>
     */
    private function months(array $years): array
    {
        $months = [];
        foreach (range(1, 12) as $month) {
            $average = fn (string $key) => array_sum(array_map(fn (array $year) => $year['months'][$month][$key], $years)) / count($years);
            $months[] = [
                'month' => $month,
                'demand_kwh' => round($average('demand'), 1),
                'production_kwh' => round($average('production'), 1),
                'used_kwh' => round($average('demand') - $average('grid'), 1),
                'surplus_kwh' => round($average('surplus'), 1),
            ];
        }

        return $months;
    }
}
