<?php

namespace App\Support\Documents;

use Illuminate\Database\Eloquent\Model;

/**
 * Orden y anidamiento de las líneas de un documento.
 *
 * El nivel (`depth`, 1 = línea principal) es estructural: agrupa líneas bajo
 * otra para la presentación, pero no cambia importes, totales ni contabilidad.
 * El padre se deduce del orden: es la línea anterior más cercana con un nivel menos.
 */
class LineHierarchy
{
    public const MAX_DEPTH = 5;

    /** @return array<string, array<int, string>> */
    public static function rules(string $prefix = 'lines'): array
    {
        return ["{$prefix}.*.depth" => ['sometimes', 'nullable', 'integer', 'between:1,'.self::MAX_DEPTH]];
    }

    /**
     * Ajusta los niveles para que formen un árbol válido: la primera línea es
     * principal y ninguna baja más de un nivel respecto a la anterior.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    public static function normalize(array $lines): array
    {
        $previous = 0;

        return array_map(function (array $line) use (&$previous): array {
            $depth = max(1, min((int) ($line['depth'] ?? 1), $previous + 1, self::MAX_DEPTH));
            $previous = $depth;

            return [...$line, 'depth' => $depth];
        }, array_values($lines));
    }

    /**
     * Asigna `parent_line_id` a las líneas ya guardadas, recorridas en su orden.
     *
     * @param  iterable<int, Model>  $lines
     */
    public static function link(iterable $lines): void
    {
        $stack = [];
        $previous = 0;

        foreach ($lines as $line) {
            $depth = max(1, min((int) ($line->depth ?: 1), $previous + 1, self::MAX_DEPTH));
            $stack = array_slice($stack, 0, $depth - 1);
            $parentId = $depth > 1 ? ($stack[$depth - 2] ?? null) : null;
            $stack[$depth - 1] = $line->getKey();
            $previous = $depth;

            $currentParent = $line->parent_line_id === null ? null : (int) $line->parent_line_id;

            if ((int) $line->depth !== $depth || $currentParent !== $parentId) {
                $line->forceFill(['depth' => $depth, 'parent_line_id' => $parentId])->saveQuietly();
            }
        }
    }
}
