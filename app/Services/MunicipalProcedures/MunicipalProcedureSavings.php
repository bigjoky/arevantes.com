<?php

namespace App\Services\MunicipalProcedures;

use App\Models\MunicipalProcedure;
use App\Support\MunicipalProcedures\MunicipalityCatalog;
use Carbon\CarbonImmutable;

/**
 * Ahorro estimado de las bonificaciones del ICIO y del IBI, calculado solo con
 * las reglas de la ordenanza y los importes que constan en el trámite.
 *
 * Resultados:
 *  - estimated: hay importes suficientes y la bonificación procede.
 *  - missing: falta algún importe; se indica cuál y no se calcula nada.
 *  - blocked: la bonificación no procede tal como está el trámite.
 *
 * Es una estimación: la liquidación y la bonificación las fija el ayuntamiento.
 */
class MunicipalProcedureSavings
{
    public function __construct(
        private readonly MunicipalityCatalog $catalog,
        private readonly MunicipalProcedureChecklist $checklist,
    ) {}

    /** @return array<string, mixed>|null */
    public function for(MunicipalProcedure $procedure, ?CarbonImmutable $today = null): ?array
    {
        $rules = $this->catalog->procedure($procedure->municipality, $procedure->type)['savings'] ?? null;
        if (! $rules || in_array($procedure->status, ['denied', 'archived'], true)) {
            return null;
        }
        $today ??= CarbonImmutable::today();

        return match ($procedure->type) {
            MunicipalityCatalog::ICIO_BONUS => $this->icio($procedure, $rules, $today),
            MunicipalityCatalog::IBI_BONUS => $this->ibi($procedure, $rules, $today),
            default => null,
        };
    }

    /** @param array<string, mixed> $rules */
    private function icio(MunicipalProcedure $procedure, array $rules, CarbonImmutable $today): array
    {
        $result = ['type' => 'icio', 'source' => $rules['source'], 'tax_rate' => $rules['tax_rate'], 'bonus_percent' => $rules['bonus_percent']];
        if ($blocked = $this->blocked($procedure, $today, ['deadline', 'grid_connected', 'voluntary', 'solar', 'municipality'])) {
            return $result + ['status' => 'blocked', 'reasons' => $blocked];
        }
        $base = $this->amount($procedure->value('budget_amount'));
        if ($base === null) {
            return $result + ['status' => 'missing', 'missing' => [MunicipalProcedureFields::LABELS['budget_amount']]];
        }
        $quota = $this->round($base * $rules['tax_rate'] / 100);
        $saving = $this->round($quota * $rules['bonus_percent'] / 100);

        return $result + [
            'status' => 'estimated',
            'base' => $base,
            'quota' => $quota,
            'saving' => $saving,
            'payable' => $this->round($quota - $saving),
            'notes' => [
                'La base del impuesto es el coste de ejecución material: si el presupuesto incluye gastos generales o beneficio industrial, la cuota real será menor.',
            ],
        ];
    }

    /** @param array<string, mixed> $rules */
    private function ibi(MunicipalProcedure $procedure, array $rules, CarbonImmutable $today): array
    {
        $result = ['type' => 'ibi', 'source' => $rules['source'], 'bonus_percent' => $rules['bonus_percent'], 'cap_percent' => $rules['annual_cap_percent_of_cost']];
        if ($blocked = $this->blocked($procedure, $today, ['dwelling', 'installation_date', 'solar', 'municipality'])) {
            return $result + ['status' => 'blocked', 'reasons' => $blocked];
        }
        $quota = $this->amount($procedure->value('ibi_annual_quota'));
        $cost = $this->amount($procedure->value('installation_cost'));
        $years = $this->checklist->ibiYears($procedure->value('installation_date'), $today);
        $missing = array_values(array_filter([
            $quota === null ? MunicipalProcedureFields::LABELS['ibi_annual_quota'] : null,
            $cost === null ? MunicipalProcedureFields::LABELS['installation_cost'] : null,
            $years === null ? MunicipalProcedureFields::LABELS['installation_date'] : null,
        ]));
        if ($missing !== []) {
            return $result + ['status' => 'missing', 'missing' => $missing];
        }
        $bonus = $this->round($quota * $rules['bonus_percent'] / 100);
        $cap = $this->round($cost * $rules['annual_cap_percent_of_cost'] / 100);
        $annual = min($bonus, $cap);
        $lost = array_values(array_diff(range($years['first'], $years['last']), $years['years']));

        return $result + [
            'status' => 'estimated',
            'annual_quota' => $quota,
            'annual_saving' => $annual,
            'capped' => $bonus > $cap,
            'years' => array_map(fn (int $year) => ['year' => $year, 'saving' => $annual], $years['years']),
            'lost_years' => $lost,
            'saving' => $this->round($annual * count($years['years'])),
            'notes' => array_values(array_filter([
                'Calculado con la cuota del último recibo; si la cuota cambia en los próximos ejercicios, el ahorro cambia en la misma proporción.',
                $lost !== [] ? 'Presentado hoy ya no alcanza '.implode(', ', $lost).': lo presentado después del 31 de enero cuenta para el ejercicio siguiente.' : null,
            ])),
        ];
    }

    /**
     * Comprobaciones que impiden la bonificación, con su motivo.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function blocked(MunicipalProcedure $procedure, CarbonImmutable $today, array $keys): array
    {
        return collect($this->checklist->for($procedure->loadMissing(['installation.customer', 'attachments']), $today))
            ->whereIn('key', $keys)
            ->where('status', 'blocked')
            ->map(fn (array $item) => $item['detail'] ?: $item['label'])
            ->values()
            ->all();
    }

    private function amount(mixed $value): ?float
    {
        return $value !== null && (float) $value > 0 ? (float) $value : null;
    }

    private function round(float $value): float
    {
        return round($value, 2);
    }
}
