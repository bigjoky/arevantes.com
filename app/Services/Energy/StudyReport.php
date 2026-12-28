<?php

namespace App\Services\Energy;

use App\Models\EnergyStudy;

/** Texto del estudio para el expediente técnico. */
class StudyReport
{
    public const LIMITS = "Estimación con precios constantes. No incluye subvenciones, cambio de tarifa, sustitución de equipos ni desgaste de la batería.\nNo comprueba sombras, estructura, protecciones ni límites eléctricos: requieren validación técnica.\nNo cuenta el ahorro en la potencia contratada.\nEn una ampliación, los excedentes actuales son los medidos y la producción nueva es la de años de sol de PVGIS: no coinciden hora a hora.";

    private const ZONES = ['peninsula' => 'Península', 'balearics' => 'Illes Balears', 'canaries' => 'Canarias', 'ceuta' => 'Ceuta', 'melilla' => 'Melilla'];

    public static function calculations(EnergyStudy $study): string
    {
        $in = $study->inputs;
        $out = $study->results;
        $lines = [
            "ESTUDIO ENERGÉTICO {$study->id} · método {$study->method_version}",
            '',
            ($out['extension'] ? 'Ampliación. Compra actual a la red: ' : 'Demanda: ').self::number($out['demand_kwh']).' kWh, del '.self::day($out['from']).' al '.self::day($out['to']).", curva horaria importada. Días completados con la media de su mes: {$out['filled_days']}. Horas estimadas por la distribuidora: {$out['estimated_hours']}.",
            'Producción: '.self::number($out['production']['kwh']).' kWh al año (entre '.self::number($out['production']['min_kwh']).' y '.self::number($out['production']['max_kwh'])."). Fuente: {$out['solar_source']}".($out['radiation_database'] ? ", {$out['radiation_database']}" : '').'.',
            '',
            'HIPÓTESIS',
            ...($out['extension'] ? ['Placas existentes: '.self::number($in['existing_kwp'], 2).' kWp. Excedentes actuales: '.self::number($out['current_surplus_kwh']).' kWh.'] : []),
            'Territorio de los horarios: '.self::ZONES[$in['zone']].'.',
            'Ubicación aproximada: '.self::number($in['latitude'], 2).'; '.self::number($in['longitude'], 2).'.',
            ...array_map(fn (array $surface) => 'Superficie de '.self::number($surface['kwp'], 2)." kWp: inclinación {$surface['tilt']}°, orientación {$surface['azimuth']}° (0 sur, -90 este, 90 oeste).", $in['surfaces']),
            'Potencia nueva de placas: '.self::number($in['kwp'], 2).' kWp. Límite del inversor: '.(isset($in['inverter_kw']) ? self::number($in['inverter_kw'], 2).' kW' : 'sin límite').'. Pérdidas: '.self::number($in['loss_percent'], 1).' %.',
            'Precio de la energía (€/kWh, '.($in['taxes_included'] ? 'impuestos incluidos' : 'sin impuestos').'): '.collect($in['prices'])->map(fn ($price, $period) => ($period === 'single' ? 'único' : $period).' '.self::number($price, 6))->implode('; ').'. Excedentes: '.self::number($in['surplus_price'], 6).'.',
            'Inversión: '.self::number($in['investment'], 2).' €. Mantenimiento: '.self::number($in['maintenance'], 2).' € al año. Pérdida anual de rendimiento: '.self::number($in['degradation_percent'], 2)." %. Horizonte: {$in['horizon_years']} años.",
        ];
        if ($battery = $in['battery'] ?? null) {
            $lines[] = 'Batería: '.self::number($battery['usable_kwh'], 2).' kWh útiles, '.self::number($battery['power_kw'], 2).' kW, eficiencia '.self::number($battery['efficiency_percent'], 1).' %, '.self::number($battery['investment'], 2).' € más.';
        }
        $lines[] = '';
        $lines[] = 'RESULTADO';
        $lines[] = 'Coste actual de la energía: '.self::number($out['current_cost'], 2).' € al año.';
        foreach ($out['scenarios'] as $name => $row) {
            $lines[] = ($name === 'battery' ? 'Con batería' : 'Sin batería').': ahorro '.self::number($row['savings'], 2).' € al año (entre '.self::number($row['savings_min'], 2).' y '.self::number($row['savings_max'], 2).'); autoconsumo '.self::number($row['self_consumption_percent'], 1).' %; cobertura '.self::number($row['coverage_percent'], 1).' %; excedentes '.self::number($row['surplus_kwh']).' kWh; recuperación '.($row['payback_years'] === null ? 'fuera del horizonte' : self::number($row['payback_years'], 1).' años').'; saldo al final '.self::number($row['net_benefit'], 2).' €.';
        }

        return implode("\n", $lines);
    }

    public static function solution(EnergyStudy $study): string
    {
        $battery = $study->inputs['battery'] ?? null;

        return ($study->results['extension'] ? 'Ampliación' : 'Instalación').' fotovoltaica de '.self::number($study->inputs['kwp'], 2).' kWp'
            .($battery ? '. Se compara sin batería y con una de '.self::number($battery['usable_kwh'], 2).' kWh útiles.' : ', sin batería.');
    }

    private static function number(float|int $value, int $decimals = 0): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    private static function day(string $date): string
    {
        return implode('/', array_reverse(explode('-', $date)));
    }
}
