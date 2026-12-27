<?php

namespace App\Services\Energy;

use App\Models\SupplyPoint;
use App\Models\SupplyPointConsumption;
use App\Models\SupplyPointImport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Compara un fichero con lo registrado y, tras la vista previa, guarda solo los días que faltan. */
class HourlyCurveImporter
{
    private const ENERGIES = ['grid', 'export', 'self_consumption', 'generation'];

    /** Sin potencia registrada, el máximo que admite una 2.0TD. */
    private const DOMESTIC_LIMIT_KW = 15;

    public function __construct(private readonly HourlyCurveReader $reader) {}

    /** @return array<string, mixed> */
    public function preview(SupplyPoint $point, UploadedFile $file, bool $replace): array
    {
        $plan = $this->plan($point, $this->reader->read($file->getRealPath()), $replace, $this->hash($file));

        return collect($plan)->except(['new', 'replaced_ids'])->all();
    }

    public function import(SupplyPoint $point, UploadedFile $file, bool $replace, string $token, User $user): SupplyPointImport
    {
        $curve = $this->reader->read($file->getRealPath());
        $hash = $this->hash($file);

        return DB::transaction(function () use ($point, $file, $curve, $hash, $replace, $token, $user): SupplyPointImport {
            $locked = SupplyPoint::query()->lockForUpdate()->findOrFail($point->id);
            $plan = $this->plan($locked, $curve, $replace, $hash);
            if (! hash_equals($plan['token'], $token)) {
                $this->fail(__('The supply point has changed since the preview. Choose the file again and review it.'));
            }
            if ($plan['new'] === []) {
                $this->fail(__('The file has no new complete days to save.'));
            }
            $locked->consumptions()->whereKey($plan['replaced_ids'])->get()->each->delete();

            $import = $locked->imports()->create([
                'created_by' => $user->id,
                'original_name' => mb_substr($file->getClientOriginalName(), -255),
                'file_hash' => $hash,
                'source_unit' => $curve['unit'],
                'starts_on' => $plan['from'],
                'ends_on' => $plan['to'],
                'days' => $plan['days'],
                'kwh' => $plan['kwh'],
                'export_kwh' => $plan['export_kwh'],
                'self_consumption_kwh' => $plan['self_consumption_kwh'],
                'generation_kwh' => $plan['generation_kwh'],
                'estimated_hours' => $plan['estimated_hours'],
                'quality' => collect($plan)->only(['gaps', 'missing_days', 'conflict_days', 'duplicates', 'invalid_rows', 'outside_holder_days', 'unfinished_days', 'already_recorded_days', 'warnings'])->all(),
            ]);
            foreach (array_chunk($plan['new'], 200, true) as $chunk) {
                DB::table('supply_point_days')->insert(array_map(fn (string $day, array $data) => [
                    'supply_point_id' => $locked->id,
                    'import_id' => $import->id,
                    'day' => $day,
                    'estimated_hours' => $data['estimated_hours'],
                    ...collect(self::ENERGIES)->mapWithKeys(fn (string $energy) => [$energy.'_kwh' => $data[$energy] === null ? null : json_encode($data[$energy])])->all(),
                ], array_keys($chunk), $chunk));
            }
            foreach ($plan['periods'] as $period) {
                // La importación ya queda en la auditoría; sus meses no se repiten uno a uno.
                (new SupplyPointConsumption)->forceFill([
                    'supply_point_id' => $locked->id, 'import_id' => $import->id, 'created_by' => $user->id, 'source' => 'distributor',
                    'starts_on' => $period['from'], 'ends_on' => $period['to'], 'kwh' => $period['kwh'],
                ])->saveQuietly();
            }

            return $import;
        });
    }

    /**
     * @param  array<string, mixed>  $curve
     * @return array<string, mixed>
     */
    private function plan(SupplyPoint $point, array $curve, bool $replace, string $hash): array
    {
        $this->ensureSameSupply($point, $curve['cups']);
        $today = today()->toDateString();
        $unfinished = $outside = 0;
        $usable = [];
        foreach ($curve['days'] as $day => $data) {
            if ($day >= $today) {
                $unfinished++;
            } elseif (($point->holder_from && $day < $point->holder_from->toDateString()) || ($point->holder_until && $day > $point->holder_until->toDateString())) {
                $outside++; // Consumo de otro titular: no se atribuye a este cliente.
            } else {
                $usable[$day] = $data;
            }
        }

        $seen = [...array_keys($curve['days']), ...$curve['incomplete'], ...$curve['conflicts']];
        $first = min($seen);
        $last = max($seen);
        $overlapping = $point->consumptions()->whereDate('starts_on', '<=', $last)->whereDate('ends_on', '>=', $first)->reorder('starts_on')->get();
        // Solo se sustituye lo escrito a mano que el fichero cubre entero, y si se pide.
        [$replaceable, $kept] = $overlapping->partition(fn (SupplyPointConsumption $row) => $row->import_id === null
            && array_diff($this->daysBetween($row->starts_on->toDateString(), $row->ends_on->toDateString()), array_keys($usable)) === []);
        $recorded = ($replace ? $kept : $overlapping)
            ->flatMap(fn (SupplyPointConsumption $row) => $this->daysBetween(max($first, $row->starts_on->toDateString()), min($last, $row->ends_on->toDateString())))->flip()->all();
        $new = array_diff_key($usable, $recorded);
        $missing = array_values(array_diff($this->daysBetween($first, $last), array_keys($curve['days'])));
        $totals = $this->totals($new);
        $replacedIds = $replace ? $replaceable->modelKeys() : [];

        return [
            'from' => array_key_first($new),
            'to' => array_key_last($new),
            'days' => count($new),
            ...$totals,
            'estimated_hours' => array_sum(array_column($new, 'estimated_hours')),
            'periods' => $this->periods($new),
            'gaps' => array_slice($this->ranges($missing), 0, 12),
            'gap_count' => count($this->ranges($missing)),
            'missing_days' => count($missing),
            'conflict_days' => count($curve['conflicts']),
            'duplicates' => $curve['duplicates'],
            'invalid_rows' => $curve['invalid_rows'],
            'outside_holder_days' => $outside,
            'unfinished_days' => $unfinished,
            'already_recorded_days' => count($usable) - count($new),
            'replaceable' => $replaceable->map(fn (SupplyPointConsumption $row) => ['from' => $row->starts_on->toDateString(), 'to' => $row->ends_on->toDateString(), 'kwh' => (float) $row->kwh])->values()->all(),
            'warnings' => $this->warnings($point, $curve, $new, $totals),
            'max_hour_kwh' => $this->maxHour($new),
            'token' => hash('sha256', json_encode([$hash, $point->id, $point->cups_key, $replace, array_keys($new), $replacedIds])),
            'new' => $new,
            'replaced_ids' => $replacedIds,
        ];
    }

    private function ensureSameSupply(SupplyPoint $point, ?string $cups): void
    {
        if ($cups === null) {
            return;
        }
        if ($point->cups_key === null) {
            $this->fail(__('Record the CUPS of this supply point first. The file belongs to :cups.', ['cups' => $cups]));
        }
        if (substr($cups, 0, 20) !== $point->cups_key) {
            $this->fail(__('The file belongs to another supply point: :cups.', ['cups' => $cups]));
        }
    }

    /**
     * @param  array<string, mixed>  $curve
     * @param  array<string, array<string, mixed>>  $new
     * @param  array<string, ?float>  $totals
     * @return list<string>
     */
    private function warnings(SupplyPoint $point, array $curve, array $new, array $totals): array
    {
        $powers = array_filter($point->contracted_power_kw ?? []);
        $limit = $powers ? max($powers) : ($point->access_tariff === '2.0TD' ? self::DOMESTIC_LIMIT_KW : null);
        $produces = ($totals['export_kwh'] ?? 0) > 0 || ($totals['self_consumption_kwh'] ?? 0) > 0 || ($totals['generation_kwh'] ?? 0) > 0;

        return array_keys(array_filter([
            'no_cups' => $curve['cups'] === null,
            'no_unit' => ! $curve['unit_declared'],
            // Vatios hora leídos como kWh, o una coma decimal perdida al abrirlo en una hoja de cálculo.
            'over_power' => $limit !== null && $this->maxHour($new) > $limit * 1.5,
            'self_consumption_not_recorded' => $produces && $point->has_self_consumption !== true,
        ]));
    }

    /** @param array<string, array<string, mixed>> $days */
    private function maxHour(array $days): float
    {
        return $days === [] ? 0.0 : (float) max(array_map(fn (array $day) => max($day['grid']), $days));
    }

    /**
     * Suma de cada energía. Nula si algún día no la trae: una suma a medias parecería completa.
     *
     * @param  array<string, array<string, mixed>>  $days
     * @return array<string, ?float>
     */
    private function totals(array $days): array
    {
        $totals = [];
        foreach (self::ENERGIES as $energy) {
            $series = array_column($days, $energy);
            $totals[$energy === 'grid' ? 'kwh' : $energy.'_kwh'] = $energy !== 'grid' && in_array(null, $series, true)
                ? null : round(array_sum(array_map(array_sum(...), $series)), 3);
        }

        return $totals;
    }

    /**
     * Meses naturales, partidos donde falte algún día.
     *
     * @param  array<string, array<string, mixed>>  $days
     * @return list<array{from: string, to: string, days: int, kwh: float}>
     */
    private function periods(array $days): array
    {
        return collect($this->ranges(array_keys($days), true))->map(function (array $range) use ($days): array {
            $kwh = array_sum(array_map(fn (string $day) => array_sum($days[$day]['grid']), $this->daysBetween($range['from'], $range['to'])));

            return [...$range, 'kwh' => round($kwh, 3)];
        })->all();
    }

    /**
     * @param  list<string>  $days  En orden.
     * @return list<array{from: string, to: string, days: int}>
     */
    private function ranges(array $days, bool $splitMonths = false): array
    {
        $ranges = [];
        foreach ($days as $day) {
            $last = array_key_last($ranges);
            if ($last !== null && CarbonImmutable::parse($ranges[$last]['to'])->addDay()->toDateString() === $day
                && (! $splitMonths || substr($ranges[$last]['to'], 0, 7) === substr($day, 0, 7))) {
                $ranges[$last]['to'] = $day;
                $ranges[$last]['days']++;
            } else {
                $ranges[] = ['from' => $day, 'to' => $day, 'days' => 1];
            }
        }

        return $ranges;
    }

    /** @return list<string> */
    private function daysBetween(string $from, string $to): array
    {
        $days = [];
        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $days[] = $day->toDateString();
        }

        return $days;
    }

    private function hash(UploadedFile $file): string
    {
        return (string) hash_file('sha256', $file->getRealPath());
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
