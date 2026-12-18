<?php

namespace App\Services\Tax\Filing;

/**
 * Official AEAT pages where a file is imported, reviewed ("Vista previa") and filed, by model and fiscal year. Only links
 * read on the AEAT Sede are listed, with the page they come from and the day they were read; a model or year the Sede
 * does not offer yet is "not available", never a guessed address.
 */
final class AeatFilingLinks
{
    private const LINKS = [
        '303' => [
            2026 => [
                'url' => 'https://www1.agenciatributaria.gob.es/wlpl/TOAE-JDIT/VentanaCensalIva?fOrigen=pre303',
                'label' => 'Modelo 303. Ejercicio 2026. Presentación y servicio de ayuda Pre303',
                'source' => 'https://sede.agenciatributaria.gob.es/Sede/procedimientoini/G414.shtml',
                'checked_on' => '2026-12-15',
            ],
        ],
    ];

    /** Where the AEAT stated, on the day it was read, that the form of a model is not open for a fiscal year yet. */
    private const NOT_OPEN = [
        '390' => ['source' => 'https://sede.agenciatributaria.gob.es/Sede/procedimientoini/G412.shtml', 'checked_on' => '2026-12-15',
            'note' => 'La Sede solo ofrece la presentación del ejercicio 2025.'],
    ];

    /** @return array{available: bool, url?: string, label?: string, source?: string, checked_on?: string, note?: string} */
    public static function for(string $model, int $year): array
    {
        if (isset(self::LINKS[$model][$year])) {
            return ['available' => true, ...self::LINKS[$model][$year]];
        }

        return ['available' => false, ...(self::NOT_OPEN[$model] ?? [])];
    }
}
