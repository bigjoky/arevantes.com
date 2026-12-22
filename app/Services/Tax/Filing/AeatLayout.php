<?php

namespace App\Services\Tax\Filing;

/**
 * Official AEAT record layouts used to build filing files, by model and fiscal year. 303 and 390 come from the record
 * layout workbooks (database/data/aeat_layouts, generated without edits); the 347 is transcribed from its PDF layout
 * "Ejercicio 2025 y siguientes". Only 2026 is available: files are generated from 2026 onwards (user decision,
 * 04/12/2026). A field is identified by "page#number" as numbered in the layout.
 */
final class AeatLayout
{
    /** Pages each model may write; the rest (simplified regime, exonerated last-period data) are not supported. */
    public const PAGES = [
        '303' => ['header' => 'DP30300', 'writable' => ['DP30301', 'DP30303', 'DP303DID'], 'required' => ['DP30301', 'DP30303']],
        '390' => ['header' => 'Pág. 0', 'writable' => ['Pág. 1', 'Pág. 2', 'Pág. 2 bis', 'Pág. 3', 'Pág. 4', 'Pág. 5', 'Pág. 6', 'Pág. 7', 'Pág. 8'],
            'required' => ['Pág. 1']],
    ];

    private const FILES = ['303' => [2026 => '303e2026'], '390' => [2026 => '390e2026']];

    /** @var array<string, array> */
    private static array $cache = [];

    public static function for(string $model, int $year): ?array
    {
        if ($model === '347') {
            return $year === 2026 ? Model347Layout::layout($year) : null;
        }
        $file = self::FILES[$model][$year] ?? null;
        if (! $file) {
            return null;
        }
        $layout = self::$cache[$file] ??= require database_path("data/aeat_layouts/{$file}.php");

        return $layout + self::PAGES[$model] + ['year' => $year];
    }

    /** Fields a draft may hold: every field and box of the writable pages, keyed by "page#number". */
    public static function editable(array $layout): array
    {
        $fields = [];
        foreach ($layout['writable'] as $page) {
            foreach ($layout['pages'][$page] ?? [] as $field) {
                if (in_array($field['kind'], ['field', 'box'], true)) {
                    $fields["{$page}#{$field['n']}"] = $field + ['page' => $page];
                }
            }
        }

        return $fields;
    }

    /** Key of the first field carrying a box on the writable pages (boxes repeated per sector are not keyed). */
    public static function boxKey(array $layout, string $box): ?string
    {
        foreach (self::editable($layout) as $key => $field) {
            if (($field['box'] ?? null) === $box) {
                return $key;
            }
        }

        return null;
    }
}
