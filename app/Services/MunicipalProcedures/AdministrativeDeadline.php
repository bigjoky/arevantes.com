<?php

namespace App\Services\MunicipalProcedures;

use App\Models\HrCalendarHoliday;
use Carbon\CarbonImmutable;

/**
 * Plazos en días hábiles (artículo 30.2 de la Ley 39/2015): se cuentan desde el
 * día siguiente a la notificación y se excluyen sábados, domingos y festivos.
 *
 * Los festivos salen del calendario de la empresa: los comunes y los locales del
 * ayuntamiento del trámite, nunca los de otro municipio. El domicilio del
 * interesado también cuenta (artículo 30.6), pero no se suma: solo alargaría el
 * plazo, y es más seguro avisar antes. Si un año no tiene
 * ningún festivo cargado, se avisa: la fecha podría quedar antes de tiempo.
 */
class AdministrativeDeadline
{
    public const DEFAULT_BUSINESS_DAYS = 10;

    public const MAX_BUSINESS_DAYS = 60;

    /** @return array{due_on: string, holidays: list<array{date: string, name: string}>, years_without_holidays: list<int>} */
    public function addBusinessDays(CarbonImmutable $notifiedOn, int $days, string $town = ''): array
    {
        $calendar = $this->holidays($notifiedOn->year, $notifiedOn->addDays($days * 3 + 30)->year, $town);
        $current = $notifiedOn->startOfDay();
        $skipped = [];
        $counted = 0;
        while ($counted < $days) {
            $current = $current->addDay();
            if ($current->isWeekend()) {
                continue;
            }
            if (isset($calendar['dates'][$current->toDateString()])) {
                $skipped[] = ['date' => $current->toDateString(), 'name' => $calendar['dates'][$current->toDateString()]];

                continue;
            }
            $counted++;
        }
        $years = range($notifiedOn->year, $current->year);

        return [
            'due_on' => $current->toDateString(),
            'holidays' => $skipped,
            'years_without_holidays' => array_values(array_diff($years, $calendar['years'])),
        ];
    }

    /** @return array{dates: array<string, string>, years: list<int>} */
    private function holidays(int $from, int $to, string $town): array
    {
        $rows = HrCalendarHoliday::between($from.'-01-01', $to.'-12-31')->in($town)
            ->orderByDesc('municipality')
            ->get(['holiday_date', 'name']);

        return [
            'dates' => $rows->mapWithKeys(fn (HrCalendarHoliday $row) => [$row->holiday_date->toDateString() => (string) $row->name])->all(),
            'years' => $rows->map(fn (HrCalendarHoliday $row) => $row->holiday_date->year)->unique()->values()->all(),
        ];
    }
}
