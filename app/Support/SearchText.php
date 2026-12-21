<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

/** Búsquedas escritas por personas: no distinguen mayúsculas ni tildes, igual en PostgreSQL y en SQLite. */
class SearchText
{
    private const FROM = 'áàäâãåéèëêíìïîóòöôõúùüûñçÁÀÄÂÃÅÉÈËÊÍÌÏÎÓÒÖÔÕÚÙÜÛÑÇ';

    private const TO = 'aaaaaaeeeeiiiiooooouuuuncaaaaaaeeeeiiiiooooouuuunc';

    /** Función que las pruebas en SQLite registran en la conexión. */
    public const SQLITE_FUNCTION = 'search_fold';

    public static function fold(?string $text): ?string
    {
        return $text === null ? null : strtr(mb_strtolower($text), array_combine(mb_str_split(self::FROM), str_split(self::TO)));
    }

    public static function contains(string $text, string $term): bool
    {
        return str_contains((string) self::fold($text), (string) self::fold($term));
    }

    /** Añade `whereSearch($columna, $texto)` y `orWhereSearch(...)`; el texto se busca tal cual, sin comodines. */
    public static function registerMacros(): void
    {
        Builder::macro('whereSearch', function ($column, ?string $term, string $boolean = 'and') {
            /** @var Builder $this */
            $wrapped = $this->getGrammar()->wrap($column);

            return $this->whereRaw(SearchText::sql($wrapped, $this->getConnection()->getDriverName())." like ? escape '!'", [SearchText::pattern((string) $term)], $boolean);
        });
        Builder::macro('orWhereSearch', function ($column, ?string $term) {
            /** @var Builder $this */
            return $this->whereSearch($column, $term, 'or');
        });
    }

    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) self::fold($term)).'%';
    }

    public static function sql(string $column, string $driver): string
    {
        return match ($driver) {
            'pgsql' => "translate(lower(($column)::text), '".self::FROM."', '".self::TO."')",
            'sqlite' => self::SQLITE_FUNCTION."($column)",
            default => "lower($column)",
        };
    }
}
