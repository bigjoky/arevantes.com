<?php

namespace App\Services\Holidays;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Reads the table of public holidays that the Dirección General de Trabajo publishes every autumn.
 * Anything out of the usual shape is rejected: a wrong holiday would alter leave days and deadlines.
 */
class OfficialHolidayTable
{
    /** Regions by the name the BOE gives to their column. */
    public const REGIONS = [
        'Andalucia' => 'Andalucía', 'Aragon' => 'Aragón', 'Asturias' => 'Asturias', 'Baleares' => 'Illes Balears',
        'Canarias' => 'Canarias', 'Cantabria' => 'Cantabria', 'CastillaLM' => 'Castilla-La Mancha', 'CastillaYL' => 'Castilla y León',
        'Cataluna' => 'Cataluña', 'Extremadura' => 'Extremadura', 'Galicia' => 'Galicia', 'Madrid' => 'Comunidad de Madrid',
        'Murcia' => 'Región de Murcia', 'Navarra' => 'Navarra', 'PaisVasco' => 'País Vasco', 'Rioja' => 'La Rioja',
        'Valencia' => 'Comunitat Valenciana', 'Ceuta' => 'Ceuta', 'Melilla' => 'Melilla',
    ];

    private const MONTHS = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    /** @return list<array{date:string,name:string,regions:list<string>}> */
    public function read(string $xml, int $year): array
    {
        $document = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $this->expect($loaded, 'not XML');
        $path = new DOMXPath($document);
        $this->expect(self::titleYear($path->evaluate('string(//metadatos/titulo)')) === $year, 'another year');
        $this->expect($path->query('//table')->length === 1, 'number of tables');
        $columns = [];
        foreach ($path->query('//table//*[@axis="comunidad"]') as $header) {
            $columns[] = substr($header->getAttribute('id'), strlen('header'));
        }
        $this->expect($columns === array_keys(self::REGIONS), 'regions');

        $days = [];
        $month = 0;
        foreach ($path->query('//table/tbody/tr') as $row) {
            $label = $path->query('./*[@axis="mes" or @axis="fecha"]', $row)->item(0);
            $this->expect($label instanceof DOMElement, 'row without label');
            $text = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $label->textContent));
            if ($label->getAttribute('axis') === 'mes') {
                $next = array_search($text, self::MONTHS, true);
                $this->expect($next !== false && $next + 1 > $month, 'month');
                $month = $next + 1;

                continue;
            }
            $this->expect(preg_match('/^(\d{1,2}) (.+?)\.?$/u', $text, $parts) === 1 && checkdate($month, (int) $parts[1], $year), 'date');
            $days[] = ['date' => sprintf('%d-%02d-%02d', $year, $month, $parts[1]), 'name' => $parts[2], 'regions' => $this->regions($path, $row, $columns)];
        }
        foreach ($columns as $region) {
            $own = array_column(array_filter($days, fn (array $day) => in_array($region, $day['regions'], true)), 'date');
            $this->expect(count($own) >= 8 && count($own) <= 14 && $own === array_unique($own), "days of $region");
        }
        $this->expect(count(array_filter($days, fn (array $day) => count($day['regions']) === count($columns))) >= 6, 'national holidays');

        return $days;
    }

    /** The year of a resolution title, or null when it is about something else. */
    public static function titleYear(string $title): ?int
    {
        return preg_match('/^Resolución .*Dirección General de Trabajo.*fiestas laborales para el año (\d{4})\.?$/u', trim($title), $parts) ? (int) $parts[1] : null;
    }

    /**
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function regions(DOMXPath $path, DOMElement $row, array $columns): array
    {
        $cells = $path->query('./td[not(@axis)]', $row);
        $this->expect($cells->length === count($columns), 'cells');
        $regions = [];
        foreach ($cells as $index => $cell) {
            $mark = (string) preg_replace('/[\s\x{00A0}]+/u', '', $cell->textContent);
            $this->expect(in_array($mark, ['', '*', '**', '***'], true), 'mark');
            if ($mark !== '') {
                $regions[] = $columns[$index];
            }
        }
        $this->expect($regions !== [], 'empty row');

        return $regions;
    }

    private function expect(bool $condition, string $what): void
    {
        if (! $condition) {
            throw new RuntimeException("Unexpected BOE holiday list: $what.");
        }
    }
}
